<?php
declare(strict_types=1);

trait MonthlyVouchers
{
    private const MONTHLY_LATE_FINE = 50_000;
    private const MONTHLY_CHARGES = ['tuition','annual','ict','lms','arrears','adjustment'];

    private function monthlyVouchers(string $method, array $parts): void
    {
        $section = $parts[1] ?? '';
        if ($section === 'charge-periods') {
            $actor = Auth::requireRole('super_admin', 'accounts');
            if ($method === 'GET') Http::json(['charges' => $this->voucherChargeSettings($this->voucherPeriod($_GET['month'] ?? date('Y-m')))]);
            Auth::requireRole('super_admin');
            if ($method !== 'POST') throw new HttpError(405, 'Method not supported.');
            $body = Http::body();
            $from = $this->voucherPeriod($body['from'] ?? null);
            $to = $this->voucherPeriod($body['to'] ?? null);
            $start = new DateTimeImmutable($from);
            $end = new DateTimeImmutable($to);
            if ($end < $start || $end > $start->modify('+119 months')) throw new HttpError(422, 'Choose a period of up to 120 months.');
            $keys = ['ict','lms','arrears','adjustment','fine'];
            $values = array_map(fn($key) => (int)$this->booleanValue($body[$key] ?? false, $key), $keys);
            $this->db->beginTransaction();
            try {
                $save = $this->db->prepare('INSERT INTO voucher_charge_periods (period,ict,lms,arrears,adjustment,fine,updated_by) VALUES (?,?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE ict=VALUES(ict),lms=VALUES(lms),arrears=VALUES(arrears),adjustment=VALUES(adjustment),fine=VALUES(fine),updated_by=VALUES(updated_by)');
                for ($month = $start; $month <= $end; $month = $month->modify('+1 month')) $save->execute([$month->format('Y-m-d'),...$values,$actor['id']]);
                $this->writeAudit($actor, 'voucher_charge_periods_saved', 'fee_period', $from, ['to'=>$to,'charges'=>array_combine($keys,$values)]);
                $this->db->commit();
            } catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
            Http::json(['success'=>true]);
        }
        if ($section === 'template' || ($parts[2] ?? '') === 'print') throw new HttpError(410, 'Voucher printing and HTML templates have been removed. Use CSV export.');
        if ($section === 'export' && $method === 'GET') {
            Auth::requireRole('accounts', 'admin', 'super_admin');
            $this->exportMonthlyVouchersCsv();
        }
        $actor = Auth::requireRole('accounts');
        if ($method === 'GET' && $section === '') {
            Http::json(['vouchers' => iterator_to_array($this->monthlyRegisterRows()), 'period' => $this->voucherPeriod($_GET['month'] ?? date('Y-m'))]);
        }
        if ($section === 'setup' && $method === 'GET') {
            $year = $this->activeYear();
            $classes = $this->db->prepare('SELECT c.id,c.name,r.tuition_minor,r.annual_minor,r.ict_minor,r.lms_minor,r.admission_minor,r.security_minor
                FROM classes c LEFT JOIN monthly_fee_rates r ON r.class_id=c.id AND r.academic_year_id=?
                WHERE c.is_active ORDER BY c.sort_order,c.name');
            $classes->execute([$year['id'] ?? 0]);
            $sections = $this->db->prepare('SELECT s.id,s.class_id,s.name,r.tuition_minor,r.annual_minor,r.admission_minor,r.security_minor
                FROM sections s JOIN classes c ON c.id=s.class_id AND c.is_active
                LEFT JOIN section_fee_rates r ON r.section_id=s.id AND r.academic_year_id=? WHERE s.is_active ORDER BY c.sort_order,c.name,s.name');
            $sections->execute([$year['id'] ?? 0]);
            Http::json(['settings'=>$this->monthlySettings(), 'year'=>$year, 'classes'=>$classes->fetchAll(), 'sections'=>$sections->fetchAll()]);
        }
        if ($section === 'settings' && $method === 'POST') $this->saveMonthlySettings($actor, Http::body());
        if ($section === 'rate' && $method === 'POST') $this->saveMonthlyRate($actor, Http::body());
        if ($section === 'generate' && $method === 'POST') {
            $body = Http::body();
            $period = $this->voucherPeriod($body['month'] ?? null);
            $annual = array_key_exists('include_annual', $body) ? $this->booleanValue($body['include_annual'], 'Annual charge') : null;
            Http::json($this->generateMonthlyVouchers($period, $annual, $actor));
        }
        $id = $this->positiveId($section, 'Voucher');
        if ($method === 'GET' && count($parts) === 2) {
            $voucher = $this->monthlyVoucher($id);
            $payments = $this->db->prepare('SELECT p.id,p.amount_minor,p.paid_on,p.method,p.reference,p.evidence_mime IS NOT NULL AS has_evidence,u.display_name AS verified_by
                FROM monthly_fee_payments p JOIN users u ON u.id=p.verified_by WHERE p.voucher_id=? ORDER BY p.id');
            $payments->execute([$id]);
            Http::json(['voucher'=>$this->monthlyPresentation($voucher), 'payments'=>$payments->fetchAll()]);
        }
        if ($method === 'GET' && count($parts) === 4 && $parts[2] === 'receipt') {
            $this->downloadReceipt('monthly',$id,$this->positiveId($parts[3],'Payment'));
        }
        if ($method === 'POST' && count($parts) === 3 && in_array($parts[2], ['adjust','payment'], true)) {
            $this->updateMonthlyVoucher($actor, $id, $parts[2], Http::body());
        }
        throw new HttpError(405, 'Voucher method was not found.');
    }

    private function voucherPeriod(mixed $input): string
    {
        if (!is_string($input) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $input)) throw new HttpError(422, 'Choose a valid fee month.');
        return $input . '-01';
    }

    private function voucherChargeSettings(string $period): array
    {
        $query = $this->db->prepare('SELECT ict,lms,arrears,adjustment,fine FROM voucher_charge_periods WHERE period=?');
        $query->execute([$period]);
        return $query->fetch() ?: ['ict'=>0,'lms'=>0,'arrears'=>0,'adjustment'=>0,'fine'=>0];
    }

    private function monthlySettings(): array
    {
        return $this->db->query('SELECT due_day,annual_charge_month,auto_generate FROM monthly_fee_settings WHERE id=1')->fetch();
    }

    private function saveMonthlySettings(array $actor, array $body): void
    {
        $day = filter_var($body['due_day'] ?? null, FILTER_VALIDATE_INT);
        $month = $body['annual_charge_month'] ?? '';
        $month = $month === '' ? null : filter_var($month, FILTER_VALIDATE_INT);
        if ($day === false || $day < 1 || $day > 28 || ($month !== null && ($month === false || $month < 1 || $month > 12))) {
            throw new HttpError(422, 'Choose a due day from 1 to 28 and a valid annual charge month.');
        }
        $automatic = $this->booleanValue($body['auto_generate'] ?? false, 'Automatic generation');
        $this->db->prepare('UPDATE monthly_fee_settings SET due_day=?,annual_charge_month=?,auto_generate=? WHERE id=1')
            ->execute([$day,$month,$automatic]);
        $this->writeAudit($actor, 'monthly_voucher_settings_saved', 'fee_settings', '1');
        Http::json(['success'=>true]);
    }

    private function monthlyMinor(mixed $input, bool $signed = false): int
    {
        if ($input === '' || $input === null || $input === '0' || $input === '0.0' || $input === '0.00') return 0;
        if ($signed && is_string($input) && str_starts_with($input, '-')) return -$this->monthlyMinor(substr($input, 1));
        return $this->feeMinor($input);
    }

    private function saveMonthlyRate(array $actor, array $body): void
    {
        $year = $this->positiveId($body['academic_year_id'] ?? null, 'Academic year');
        $class = $this->positiveId($body['class_id'] ?? null, 'Class');
        $values = array_map(fn ($field) => $this->monthlyMinor($body[$field] ?? ''), ['tuition','annual','ict','lms','admission','security']);
        $find = $this->db->prepare('SELECT 1 FROM academic_years y JOIN classes c ON c.id=? AND c.is_active WHERE y.id=? AND y.status="active"');
        $find->execute([$class,$year]);
        if (!$find->fetchColumn()) throw new HttpError(422, 'Choose an active class in the active academic year.');
        if (($body['section_id'] ?? '') !== '') {
            $section = $this->positiveId($body['section_id'], 'Section');
            $findSection = $this->db->prepare('SELECT 1 FROM sections WHERE id=? AND class_id=? AND is_active=1');
            $findSection->execute([$section, $class]);
            if (!$findSection->fetchColumn()) throw new HttpError(422, 'Choose an active section in the selected class.');
            $this->db->prepare('INSERT INTO section_fee_rates (academic_year_id,section_id,tuition_minor,annual_minor,admission_minor,security_minor)
                VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE tuition_minor=VALUES(tuition_minor),annual_minor=VALUES(annual_minor),admission_minor=VALUES(admission_minor),security_minor=VALUES(security_minor)')
                ->execute([$year,$section,$values[0],$values[1],$values[4],$values[5]]);
            $this->writeAudit($actor, 'section_fee_rate_saved', 'section', (string)$section);
            Http::json(['success'=>true]);
        }
        $this->db->prepare('INSERT INTO monthly_fee_rates (academic_year_id,class_id,tuition_minor,annual_minor,ict_minor,lms_minor,admission_minor,security_minor)
            SELECT y.id,c.id,?,?,?,?,?,? FROM academic_years y JOIN classes c ON c.id=? AND c.is_active WHERE y.id=? AND y.status="active"
            ON DUPLICATE KEY UPDATE tuition_minor=VALUES(tuition_minor),annual_minor=VALUES(annual_minor),ict_minor=VALUES(ict_minor),
                lms_minor=VALUES(lms_minor),admission_minor=VALUES(admission_minor),security_minor=VALUES(security_minor)')
            ->execute([...$values,$class,$year]);
        $this->writeAudit($actor, 'monthly_fee_rate_saved', 'class', (string)$class);
        Http::json(['success'=>true]);
    }

    public function runMonthlyVoucherSchedule(): array
    {
        $today = new DateTimeImmutable('today');
        $settings = $this->monthlySettings();
        if (!$settings['auto_generate']) return ['skipped'=>'Automatic generation is disabled.'];
        if ($today->format('j') === $today->format('t')) {
            $period = $today->modify('first day of next month')->format('Y-m-d');
        } elseif ((int)$today->format('j') <= (int)$settings['due_day']) {
            $period = $today->modify('first day of this month')->format('Y-m-d');
        } else {
            return ['skipped'=>'Outside the month-end generation window.'];
        }
        if (!$this->activeYear()) return ['skipped'=>'No active academic year.'];
        return $this->generateMonthlyVouchers($period, null, null);
    }

    private function generateMonthlyVouchers(string $period, ?bool $annual, ?array $actor): array
    {
        $this->db->beginTransaction();
        try {
            $settings = $this->db->query('SELECT * FROM monthly_fee_settings WHERE id=1 FOR UPDATE')->fetch();
            $year = $this->db->query('SELECT id,starts_on,ends_on FROM academic_years WHERE status="active" FOR UPDATE')->fetch();
            if (!$year) throw new HttpError(422, 'Set an active academic year before generating vouchers.');
            $lastDay = (new DateTimeImmutable($period))->modify('last day of this month')->format('Y-m-d');
            if (($year['starts_on'] && $lastDay < $year['starts_on']) || ($year['ends_on'] && $period > $year['ends_on'])) {
                throw new HttpError(422, 'Choose a month within the active academic year.');
            }
            $addAnnual = $annual ?? (int)$settings['annual_charge_month'] === (int)substr($period, 5, 2);
            $due = substr($period, 0, 8) . str_pad((string)$settings['due_day'], 2, '0', STR_PAD_LEFT);
            $permitted = $this->voucherChargeSettings($period);
            $students = $this->db->prepare('SELECT e.student_id,st.full_name,st.admission_number,f.father_name,
                c.name AS class_name,s.name AS section_name,COALESCE(sr.tuition_minor,r.tuition_minor) AS tuition_minor,COALESCE(sr.annual_minor,r.annual_minor) AS annual_minor,r.ict_minor,r.lms_minor,
                v.id AS existing, old.consumer_number,old.bill_number, first_fee.line_items,
                COALESCE(first_fee.tuition_period,DATE_FORMAT(first_fee.due_on,"%Y-%m-01")) AS tuition_period,
                EXISTS(SELECT 1 FROM monthly_fee_vouchers av WHERE av.student_id=e.student_id AND av.academic_year_id=e.academic_year_id AND av.annual_minor>0) AS annual_billed
                FROM student_enrollments e JOIN students st ON st.id=e.student_id
                JOIN sections s ON s.id=e.section_id JOIN classes c ON c.id=s.class_id
                LEFT JOIN student_family_profiles f ON f.student_id=st.id
                LEFT JOIN monthly_fee_rates r ON r.academic_year_id=e.academic_year_id AND r.class_id=c.id
                LEFT JOIN section_fee_rates sr ON sr.academic_year_id=e.academic_year_id AND sr.section_id=s.id
                LEFT JOIN monthly_fee_vouchers v ON v.student_id=e.student_id AND v.period=?
                LEFT JOIN monthly_fee_vouchers old ON old.id=(SELECT last.id FROM monthly_fee_vouchers last
                    WHERE last.student_id=e.student_id AND last.period < ? ORDER BY last.period DESC LIMIT 1)
                LEFT JOIN admission_fee_challans first_fee ON first_fee.enrollment_id=e.id AND first_fee.issued_at IS NOT NULL
                WHERE e.academic_year_id=? AND e.status="active" AND (e.starts_on IS NULL OR e.starts_on <= ?)');
            $students->execute([$period,$period,$year['id'],$lastDay]);
            $insert = $this->db->prepare('INSERT INTO monthly_fee_vouchers (student_id,academic_year_id,period,issued_on,due_on,student_name,
                father_name,admission_number,class_name,section_name,consumer_number,bill_number,tuition_minor,annual_minor,ict_minor,lms_minor,total_minor,late_fine_minor)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $counts = ['period'=>$period,'created'=>0,'existing'=>0,'missing_rates'=>0,'zero_total'=>0];
            foreach ($students->fetchAll() as $student) {
                if ($student['existing']) { $counts['existing']++; continue; }
                if ($student['tuition_minor'] === null) { $counts['missing_rates']++; continue; }
                $lines = $student['line_items'] ? json_decode($student['line_items'],true,flags:JSON_THROW_ON_ERROR) : [];
                $first = array_map(fn($line) => $this->feeCategory($line['label']), $lines);
                $tuition = $student['tuition_period'] === $period && in_array('tuition',$first,true) ? 0 : (int)$student['tuition_minor'];
                $annualMinor = $addAnnual && !$student['annual_billed'] && !in_array('annual',$first,true) ? (int)$student['annual_minor'] : 0;
                $ict = $permitted['ict'] ? (int)$student['ict_minor'] : 0;
                $lms = $permitted['lms'] ? (int)$student['lms_minor'] : 0;
                $total = $tuition + $annualMinor + $ict + $lms;
                if ($total === 0) { $counts['zero_total']++; continue; }
                if ($total > 999_999_999) throw new HttpError(422, 'A class fee total exceeds the maximum voucher amount.');
                $insert->execute([$student['student_id'],$year['id'],$period,date('Y-m-d'),$due,$student['full_name'],
                    $student['father_name'],$student['admission_number'],$student['class_name'],$student['section_name'],
                    $student['consumer_number'],$student['bill_number'],$tuition,$annualMinor,$ict,$lms,$total,$permitted['fine'] ? self::MONTHLY_LATE_FINE : 0]);
                $counts['created']++;
            }
            if ($counts['created'] > 0) $this->writeAudit($actor ?? [], 'monthly_vouchers_generated', 'fee_month', $period, $counts);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        return $counts;
    }

    private function monthlyNumber(int $id): string
    {
        return 'BMSS-M-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    }

    private function monthlyPresentation(array $row, ?array $permissions = null): array
    {
        $row['voucher_number'] = $this->monthlyNumber((int)$row['id']);
        $row['balance_minor'] = (int)$row['total_minor'] - (int)$row['paid_minor'];
        $row['overdue'] = $row['balance_minor'] > 0 && $row['due_on'] < date('Y-m-d');
        $row['status'] = !$row['balance_minor'] ? 'Paid' : ((int)$row['paid_minor'] ? 'Partially paid' : 'Issued');
        $row['charge_permissions'] = $permissions ?? $this->voucherChargeSettings($row['period']);
        return $row;
    }

    private function monthlyVoucher(int $id, bool $lock = false): array
    {
        $query = $this->db->prepare('SELECT * FROM monthly_fee_vouchers WHERE id=?' . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$id]);
        $voucher = $query->fetch();
        if (!$voucher) throw new HttpError(404, 'Voucher was not found.');
        return $voucher;
    }

    private function updateMonthlyVoucher(array $actor, int $id, string $action, array $body): void
    {
        $this->db->beginTransaction();
        try {
            $row = $this->monthlyVoucher($id, true);
            if ($action === 'adjust') {
                if ((int)$row['paid_minor'] > 0) throw new HttpError(409, 'Charges cannot be edited after a payment is verified.');
                $values = array_map(fn ($field) => $this->monthlyMinor($body[$field] ?? null, $field === 'adjustment'), self::MONTHLY_CHARGES);
                $permitted = $this->voucherChargeSettings($row['period']);
                foreach (self::MONTHLY_CHARGES as $index => $field) {
                    if (array_key_exists($field, $permitted) && !$permitted[$field] && $values[$index] !== (int)$row[$field.'_minor']) {
                        throw new HttpError(403, 'This charge is not enabled for the voucher month.');
                    }
                }
                $total = array_sum($values) + (int)$row['fine_minor'];
                $due = $this->nullableDate($body['due_on'] ?? null);
                if ($total <= 0 || $total > 999_999_999 || !$due) throw new HttpError(422, 'Enter a valid due date and a positive voucher total.');
                $this->db->prepare('UPDATE monthly_fee_vouchers SET tuition_minor=?,annual_minor=?,ict_minor=?,lms_minor=?,arrears_minor=?,
                    adjustment_minor=?,total_minor=?,due_on=?,consumer_number=?,bill_number=? WHERE id=?')
                    ->execute([...$values,$total,$due,$this->nullableString($body['consumer_number'] ?? null,80),
                        $this->nullableString($body['bill_number'] ?? null,100),$id]);
            } else {
                $this->recordMonthlyPayment($actor, $row, $body);
            }
            $this->writeAudit($actor, 'monthly_voucher_' . $action, 'monthly_fee_voucher', (string)$id);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000' && $action === 'payment') {
                throw new HttpError(409, 'This payment reference was already recorded for the voucher.');
            }
            throw $error;
        }
        Http::json(['success'=>true]);
    }

    private function recordMonthlyPayment(array $actor, array $row, array $body): void
    {
        $payment = $this->feeMinor($body['amount'] ?? null);
        $date = $this->nullableDate($body['paid_on'] ?? null);
        $ref = $this->nullableString($body['reference'] ?? null, 100);
        $method = $body['method'] ?? '';
        if (!$date || $date > date('Y-m-d') || !$ref || !in_array($method, ['one_bill','bank_receipt','bank_transfer'], true)) {
            throw new HttpError(422, 'Enter the payment date, verification method, and reference.');
        }
        if ((int)$row['paid_minor'] >= (int)$row['total_minor']) throw new HttpError(409, 'This voucher is already paid.');
        $newFine = $date > $row['due_on'] && !(int)$row['fine_minor'] ? (int)$row['late_fine_minor'] : 0;
        $total = (int)$row['total_minor'] + $newFine;
        $paid = (int)$row['paid_minor'] + $payment;
        if ($paid > $total) throw new HttpError(422, 'This payment exceeds the outstanding balance.');
        $evidence = $this->receiptEvidence($body);
        if ($method === 'one_bill') $this->claimOneBillPayment($actor, 'monthly', (int)$row['id'], $ref);
        $this->db->prepare('INSERT INTO monthly_fee_payments (voucher_id,amount_minor,method,reference,paid_on,verified_by,evidence_mime,evidence_blob)
            VALUES (?,?,?,?,?,?,?,?)')->execute([$row['id'],$payment,$method,$ref,$date,$actor['id'],...$evidence]);
        $this->db->prepare('UPDATE monthly_fee_vouchers SET paid_minor=?,fine_minor=fine_minor+?,total_minor=? WHERE id=?')
            ->execute([$paid,$newFine,$total,$row['id']]);
    }

}
