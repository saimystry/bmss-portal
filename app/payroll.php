<?php
declare(strict_types=1);

trait Payroll
{
    private const PAYROLL_ADJUSTMENTS = ['allowance','deduction','tax','advance','attendance'];

    private function payroll(string $method, array $parts): void
    {
        $actor = Auth::requireRole('accounts', 'hr', 'principal');
        $section = $parts[1] ?? '';
        if ($method === 'GET' && $section === '') {
            $where = match ($actor['role']) {
                'accounts' => '1=1', 'principal' => 'b.state <> "draft"', default => 'b.reviewer_id=? AND b.state <> "draft"',
            };
            $query = $this->db->prepare("SELECT b.id,b.period,b.state,u.display_name AS reviewer_name,
                COUNT(e.id) AS employees,SUM(e.net_minor) AS net_minor,COUNT(e.paid_on) AS paid_count
                FROM payroll_batches b JOIN users u ON u.id=b.reviewer_id LEFT JOIN payroll_entries e ON e.batch_id=b.id
                WHERE $where GROUP BY b.id,b.period,b.state,u.display_name ORDER BY b.period DESC");
            $query->execute($actor['role'] === 'hr' ? [$actor['id']] : []);
            Http::json(['batches'=>$query->fetchAll()]);
        }
        if ($section === 'setup') {
            Auth::requireRole('accounts');
            if ($method === 'GET') {
                $staff = $this->db->query('SELECT id,display_name,employee_number,role FROM users WHERE is_active ORDER BY display_name')->fetchAll();
                $reviewers = $this->db->query('SELECT DISTINCT u.id,u.display_name FROM users u LEFT JOIN user_workspace_roles w ON w.user_id=u.id
                    WHERE u.is_active AND (u.role IN ("accounts","hr") OR w.role IN ("accounts","hr")) ORDER BY u.display_name')->fetchAll();
                $settings = $this->payrollAutomationSettings();
                Http::json(['staff'=>$staff, 'reviewers'=>$reviewers, 'reviewer_id'=>$settings['reviewer_id'], 'automation'=>$settings]);
            }
            Http::requireMethod('POST');
            $reviewer = $this->positiveId(Http::body()['reviewer_id'] ?? null, 'Reviewer');
            if ((int)$actor['id'] === $reviewer || !$this->validPayrollReviewer($reviewer)) {
                throw new HttpError(422, 'Choose another active Accounts or HR user as reviewer.');
            }
            $this->db->prepare('UPDATE payroll_settings SET reviewer_id=? WHERE id=1')->execute([$reviewer]);
            $this->writeAudit($actor, 'payroll_reviewer_updated', 'payroll_settings', '1');
            Http::json(['success'=>true]);
        }
        if ($section === 'schedule' && $method === 'POST') {
            Auth::requireRole('accounts');
            $body = Http::body();
            $enabled = $this->booleanValue($body['enabled'] ?? false, 'Automatic draft');
            $day = $body['day'] ?? '';
            if ($enabled && $day !== 'last' && (!is_numeric($day) || (string)(int)$day !== (string)$day || (int)$day < 20 || (int)$day > 28)) {
                throw new HttpError(422, 'Choose the last day of the month or a day from 20 to 28.');
            }
            $settings = $this->payrollAutomationSettings();
            if ($enabled && (!$settings['reviewer_id'] || (int)$settings['reviewer_id'] === (int)$actor['id'])) {
                throw new HttpError(422, 'Set a different payroll reviewer first.');
            }
            $this->db->prepare('UPDATE payroll_settings SET auto_day=?,auto_preparer_id=? WHERE id=1')
                ->execute([$enabled ? ($day === 'last' ? 31 : (int)$day) : null, $enabled ? $actor['id'] : null]);
            $this->writeAudit($actor, 'payroll_schedule_saved', 'payroll_settings', '1');
            Http::json(['success'=>true]);
        }
        if ($section === 'recurring' && count($parts) === 3) {
            Auth::requireRole('accounts');
            $employee = $this->positiveId($parts[2], 'Employee');
            if ($method === 'GET') {
                $query = $this->db->prepare('SELECT allowance_minor,deduction_minor,tax_minor FROM payroll_recurring_adjustments WHERE user_id=?');
                $query->execute([$employee]);
                Http::json(['recurring'=>$query->fetch() ?: null]);
            }
            Http::requireMethod('POST');
            $body = Http::body();
            $values = array_map(fn($key) => $this->monthlyMinor($body[$key] ?? null), ['allowance','deduction','tax']);
            $check = $this->db->prepare('SELECT 1 FROM users WHERE id=? AND is_active');
            $check->execute([$employee]);
            if (!$check->fetchColumn()) throw new HttpError(422, 'Choose an active employee.');
            $this->db->prepare('INSERT INTO payroll_recurring_adjustments(user_id,allowance_minor,deduction_minor,tax_minor) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE allowance_minor=VALUES(allowance_minor),deduction_minor=VALUES(deduction_minor),tax_minor=VALUES(tax_minor)')
                ->execute([$employee,...$values]);
            $this->writeAudit($actor, 'payroll_recurring_saved', 'user', (string)$employee);
            Http::json(['success'=>true]);
        }
        if ($section === 'salary' && count($parts) === 3) {
            Auth::requireRole('accounts');
            $user = $this->positiveId($parts[2], 'Employee');
            if ($method === 'GET') {
                $query = $this->db->prepare('SELECT h.effective_month,h.salary_minor,h.note,h.recorded_at,u.display_name AS recorded_by
                    FROM staff_salary_history h JOIN users u ON u.id=h.recorded_by WHERE h.user_id=? ORDER BY h.effective_month DESC');
                $query->execute([$user]);
                Http::json(['history'=>$query->fetchAll()]);
            }
            if ($method === 'POST') {
                $body = Http::body();
                $period = $this->voucherPeriod($body['month'] ?? null);
                try {
                    $this->db->prepare('INSERT INTO staff_salary_history(user_id,effective_month,salary_minor,note,recorded_by) VALUES (?,?,?,?,?)')
                        ->execute([$user,$period,$this->feeMinor($body['salary'] ?? null),$this->nullableString($body['note'] ?? null,500),$actor['id']]);
                } catch (PDOException $error) {
                    if ($error->getCode() === '23000') throw new HttpError(409, 'A salary already exists for that effective month, or the employee was removed.');
                    throw $error;
                }
                $this->writeAudit($actor, 'staff_salary_recorded', 'user', (string)$user);
                Http::json(['success'=>true],201);
            }
        }
        if ($section === 'generate' && $method === 'POST') $this->preparePayroll(Auth::requireRole('accounts'), Http::body());
        $id = $this->positiveId($section, 'Payroll');
        if ($method === 'GET' && count($parts) === 2) {
            $batch = $this->payrollBatch($id);
            $this->requirePayrollView($actor, $batch);
            $entries = $this->db->prepare('SELECT * FROM payroll_entries WHERE batch_id=? ORDER BY employee_name,id');
            $entries->execute([$id]);
            $rows = $entries->fetchAll();
            if ($actor['role'] !== 'accounts') {
                foreach ($rows as &$row) unset($row['payment_reference']);
                unset($row);
            }
            Http::json(['batch'=>$batch, 'entries'=>$rows]);
        }
        if ($method === 'POST' && count($parts) === 3) $this->updatePayroll($actor, $id, $parts[2], Http::body());
        throw new HttpError(405, 'Payroll method was not found.');
    }

    private function payrollBatch(int $id, bool $lock = false): array
    {
        $query = $this->db->prepare('SELECT b.*,u.display_name AS reviewer_name FROM payroll_batches b JOIN users u ON u.id=b.reviewer_id
            WHERE b.id=?' . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$id]);
        $row = $query->fetch();
        if (!$row) throw new HttpError(404, 'Salary sheet was not found.');
        return $row;
    }

    private function requirePayrollView(array $actor, array $batch): void
    {
        if ($actor['role'] === 'accounts') return;
        if ($batch['state'] !== 'draft' && ($actor['role'] === 'principal' || (int)$batch['reviewer_id'] === (int)$actor['id'])) return;
        throw new HttpError(403, 'This salary sheet is unavailable in your workspace.');
    }

    private function preparePayroll(array $actor, array $body): void
    {
        $result = $this->buildPayroll($this->voucherPeriod($body['month'] ?? null), $actor);
        Http::json($result, $result['created'] ? 201 : 200);
    }

    private function payrollAutomationSettings(): array
    {
        return $this->db->query('SELECT reviewer_id,auto_day,auto_preparer_id FROM payroll_settings WHERE id=1')->fetch();
    }

    private function validPayrollReviewer(int $reviewer): bool
    {
        $find = $this->db->prepare('SELECT u.id FROM users u WHERE u.id=? AND u.is_active AND
            (u.role IN ("accounts","hr") OR (u.role="admission_officer" AND EXISTS(
                SELECT 1 FROM user_workspace_roles w WHERE w.user_id=u.id AND w.role IN ("accounts","hr"))))');
        $find->execute([$reviewer]);
        return (bool)$find->fetchColumn();
    }

    private function runPayrollSchedule(): array
    {
        $settings = $this->payrollAutomationSettings();
        if (!$settings['auto_day']) return ['skipped'=>'Automatic payroll drafts are disabled.'];
        $today = new DateTimeImmutable('today');
        $trigger = min((int)$settings['auto_day'], (int)$today->format('t'));
        $period = null;
        if ((int)$today->format('j') >= $trigger) $period = $today->format('Y-m-01');
        elseif ((int)$today->format('j') <= 7) $period = $today->modify('first day of last month')->format('Y-m-d');
        if ($period === null) return ['skipped'=>'Outside the scheduled payroll window.'];
        $preparer = $this->db->prepare('SELECT u.id FROM users u WHERE u.id=? AND u.is_active AND NOT u.must_change_password
            AND (u.role="accounts" OR (u.role IN ("hr","admission_officer") AND EXISTS(
                SELECT 1 FROM user_workspace_roles w WHERE w.user_id=u.id AND w.role="accounts")))');
        $preparer->execute([$settings['auto_preparer_id']]);
        $id = $preparer->fetchColumn();
        if (!$id) throw new HttpError(409, 'The payroll schedule owner needs active Accounts access.');
        return $this->buildPayroll($period, ['id'=>(int)$id,'role'=>'accounts'], true);
    }

    private function buildPayroll(string $period, array $actor, bool $automatic = false): array
    {
        $this->db->beginTransaction();
        try {
            $settings = $this->db->query('SELECT reviewer_id,auto_day,auto_preparer_id FROM payroll_settings WHERE id=1 FOR UPDATE')->fetch();
            $find = $this->db->prepare('SELECT id,state,reviewer_id FROM payroll_batches WHERE period=? FOR UPDATE');
            $find->execute([$period]);
            $existing = $find->fetch();
            if ($automatic && ($existing || !$settings['auto_day'] || (int)$settings['auto_preparer_id'] !== (int)$actor['id'])) {
                $this->db->commit();
                return ['skipped'=>$existing ? 'A salary sheet already exists for this month.' : 'The payroll schedule changed.'];
            }
            if ($existing && !in_array($existing['state'], ['draft','returned'], true)) throw new HttpError(409, 'This salary sheet is no longer editable.');
            $reviewer = $existing ? (int)$existing['reviewer_id'] : (int)$settings['reviewer_id'];
            if (!$this->validPayrollReviewer($reviewer) || $reviewer === (int)$actor['id']) {
                throw new HttpError(422, 'Select a different active reviewer before preparing payroll.');
            }
            $employees = $this->db->prepare('SELECT u.id,u.display_name,u.employee_number,h.salary_minor,
                COALESCE(p.allowance_minor,0) AS allowance_minor,COALESCE(p.deduction_minor,0) AS deduction_minor,COALESCE(p.tax_minor,0) AS tax_minor
                FROM users u LEFT JOIN staff_salary_history h ON h.id=(SELECT s.id FROM staff_salary_history s
                    WHERE s.user_id=u.id AND s.effective_month<=? ORDER BY s.effective_month DESC LIMIT 1)
                LEFT JOIN payroll_recurring_adjustments p ON p.user_id=u.id
                WHERE u.is_active ORDER BY u.id');
            $employees->execute([$period]);
            $rows = $employees->fetchAll();
            $configured = array_values(array_filter($rows, static fn($row) => $row['salary_minor'] !== null));
            if (!$configured) throw new HttpError(422, 'Record at least one employee salary first.');
            if (!$existing) {
                $this->db->prepare('INSERT INTO payroll_batches(period,prepared_by,reviewer_id) VALUES (?,?,?)')->execute([$period,$actor['id'],$reviewer]);
            }
            $batch = $existing ? (int)$existing['id'] : (int)$this->db->lastInsertId();
            $insert = $this->db->prepare('INSERT INTO payroll_entries(batch_id,user_id,employee_name,employee_number,base_minor,allowance_minor,deduction_minor,tax_minor,net_minor)
                VALUES (?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)');
            $findEmployee = $this->db->prepare('SELECT user_id FROM payroll_entries WHERE batch_id=?');
            $findEmployee->execute([$batch]);
            $present = array_fill_keys($findEmployee->fetchAll(PDO::FETCH_COLUMN), true);
            foreach ($configured as $row) {
                if (isset($present[$row['id']])) continue;
                $net = (int)$row['salary_minor'] + (int)$row['allowance_minor'] - (int)$row['deduction_minor'] - (int)$row['tax_minor'];
                if ($net < 0 || $net > 999_999_999) throw new HttpError(422, 'Check the recurring payroll amounts for ' . $row['display_name'] . '.');
                $insert->execute([$batch,$row['id'],$row['display_name'],$row['employee_number'],$row['salary_minor'],
                    $row['allowance_minor'],$row['deduction_minor'],$row['tax_minor'],$net]);
            }
            $this->writeAudit($actor, 'payroll_generated', 'payroll_batch', (string)$batch, ['automatic'=>$automatic]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000') throw new HttpError(409, 'This month already has a salary sheet.');
            throw $error;
        }
        return ['id'=>$batch,'created'=>!$existing,'period'=>$period,'missing_salaries'=>count($rows)-count($configured)];
    }

    private function updatePayroll(array $actor, int $id, string $action, array $body): void
    {
        $this->db->beginTransaction();
        try {
            $batch = $this->payrollBatch($id, true);
            $this->requirePayrollView($actor, $batch);
            if ($action === 'review') {
                if ($actor['role'] === 'principal' || (int)$actor['id'] !== (int)$batch['reviewer_id']
                    || (int)$actor['id'] === (int)$batch['submitted_by'] || $batch['state'] !== 'submitted') {
                    throw new HttpError(403, 'Only the assigned reviewer can review a submitted salary sheet.');
                }
                $decision = $body['decision'] ?? '';
                $note = $this->nullableString($body['note'] ?? null,500);
                if (!in_array($decision,['approved','returned'],true) || ($decision === 'returned' && !$note)) {
                    throw new HttpError(422, 'Choose Approve or give instructions for a returned sheet.');
                }
                $this->db->prepare('UPDATE payroll_batches SET state=?,reviewed_at=CURRENT_TIMESTAMP,review_note=? WHERE id=?')->execute([$decision,$note,$id]);
            } else {
                Auth::requireRole('accounts');
                if ($action === 'submit') {
                    if (!in_array($batch['state'],['draft','returned'],true) || (int)$batch['reviewer_id'] === (int)$actor['id']) throw new HttpError(409, 'Only an editable sheet with a different reviewer can be submitted.');
                    $this->db->prepare('UPDATE payroll_batches SET state="submitted",submitted_by=?,submitted_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$actor['id'],$id]);
                } elseif ($action === 'entry' || $action === 'paid') {
                    $entry = $this->positiveId($body['entry_id'] ?? null, 'Employee entry');
                    $query = $this->db->prepare('SELECT * FROM payroll_entries WHERE id=? AND batch_id=? FOR UPDATE');
                    $query->execute([$entry,$id]);
                    $row = $query->fetch();
                    if (!$row) throw new HttpError(404, 'Salary entry was not found.');
                    if ($action === 'entry') {
                        if (!in_array($batch['state'],['draft','returned'],true)) throw new HttpError(409, 'The salary sheet is locked for edits.');
                        $values = array_map(fn($key) => $this->monthlyMinor($body[$key] ?? null), self::PAYROLL_ADJUSTMENTS);
                        $net = (int)$row['base_minor'] + $values[0] - array_sum(array_slice($values,1));
                        if ($net < 0 || $net > 999_999_999) throw new HttpError(422, 'Adjustments produce an invalid net salary.');
                        $this->db->prepare('UPDATE payroll_entries SET allowance_minor=?,deduction_minor=?,tax_minor=?,advance_minor=?,attendance_minor=?,net_minor=? WHERE id=?')
                            ->execute([...$values,$net,$entry]);
                    } else {
                        if ($batch['state'] !== 'approved' || $row['paid_on']) throw new HttpError(409, 'Only unpaid entries on an approved sheet can be marked paid.');
                        $date = $this->nullableDate($body['paid_on'] ?? null);
                        $ref = $this->nullableString($body['reference'] ?? null,100);
                        if (!$date || $date > date('Y-m-d') || !$ref) throw new HttpError(422, 'Enter the payment date and reference.');
                        $this->db->prepare('UPDATE payroll_entries SET paid_on=?,payment_reference=?,paid_by=? WHERE id=?')->execute([$date,$ref,$actor['id'],$entry]);
                    }
                } else {
                    throw new HttpError(404, 'Payroll action was not found.');
                }
            }
            $this->writeAudit($actor, 'payroll_' . $action, 'payroll_batch', (string)$id);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        Http::json(['success'=>true]);
    }
}
