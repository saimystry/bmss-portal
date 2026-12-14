<?php
declare(strict_types=1);

trait AdmissionFees
{
    private const ADMISSION_FEE_COLUMNS = 'SELECT f.*, e.student_id, y.id AS academic_year_id, e.status AS enrollment_status,
        y.name AS academic_year, y.status AS year_status, COALESCE(st.full_name, ap.full_name) AS full_name,
        st.admission_number, ap.status AS application_status, ap.registration_amount_minor, ap.registration_method,
        COALESCE(ap.registration_collected_minor, CASE WHEN ap.registration_method IN ("office", "bank_transfer") THEN ap.registration_amount_minor ELSE 0 END) AS registration_collected_minor,
        COALESCE(sf.father_name,NULLIF(JSON_UNQUOTE(JSON_EXTRACT(ap.profile,"$.family.father_name")),"null")) AS father_name,
        c.id AS class_id, c.name AS class_name, sec.id AS section_id, sec.name AS section_name
        FROM admission_fee_challans f
        LEFT JOIN admission_applications ap ON ap.id = f.application_id
        LEFT JOIN student_enrollments e ON e.id = f.enrollment_id
        LEFT JOIN students st ON st.id = e.student_id
        LEFT JOIN student_family_profiles sf ON sf.student_id = st.id
        JOIN academic_years y ON y.id = COALESCE(e.academic_year_id, ap.academic_year_id)
        JOIN sections sec ON sec.id = COALESCE(e.section_id, ap.section_id) JOIN classes c ON c.id = sec.class_id';

    private function admissionFeeChallans(string $method, array $parts): void
    {
        $actor = Auth::requireRole('accounts', 'admission_officer', 'admin', 'super_admin');
        $count = count($parts);
        if ($method === 'GET' && $count === 2 && $parts[1] === 'export') $this->exportAdmissionFeeChallansCsv();
        if ($method === 'GET' && $count === 1) $this->admissionFeeList();
        if ($method === 'GET' && $count === 3 && $parts[1] === 'student') {
            Auth::requireRole('admission_officer', 'admin', 'super_admin');
            $id = $this->positiveId($parts[2], 'Student');
            $query = $this->db->prepare(self::ADMISSION_FEE_COLUMNS . ' WHERE e.student_id = ? ORDER BY f.id DESC');
            $query->execute([$id]);
            Http::json(['challans' => array_map($this->feePresentation(...), $query->fetchAll())]);
        }
        if ($method === 'POST' && $count === 1) {
            Auth::requireRole('admission_officer');
            $this->requestAdmissionFee($actor, Http::body());
        }
        $id = $this->positiveId($parts[1] ?? null, 'Challan');
        if ($method === 'GET' && $count === 2) {
            $query = $this->db->prepare(self::ADMISSION_FEE_COLUMNS . ' WHERE f.id = ?');
            $query->execute([$id]);
            $row = $query->fetch();
            if (!$row) throw new HttpError(404, 'Challan was not found.');
            $ledger = [];
            $suggested = [];
            if ($actor['role'] === 'accounts') {
                $payments = $this->db->prepare('SELECT p.id, p.amount_minor, p.payment_reference, p.paid_on, p.verified_at, p.method, p.evidence_mime IS NOT NULL AS has_evidence,
                    u.display_name AS verified_by_name FROM admission_fee_payments p JOIN users u ON u.id = p.verified_by
                    WHERE p.challan_id = ? ORDER BY p.id');
                $payments->execute([$id]);
                $ledger = $payments->fetchAll();
                $rates = $this->db->prepare('SELECT COALESCE(sr.admission_minor,r.admission_minor) AS admission_minor,
                    COALESCE(sr.security_minor,r.security_minor) AS security_minor,COALESCE(sr.tuition_minor,r.tuition_minor) AS tuition_minor,
                    COALESCE(sr.annual_minor,r.annual_minor) AS annual_minor FROM sections s
                    LEFT JOIN monthly_fee_rates r ON r.academic_year_id=? AND r.class_id=s.class_id
                    LEFT JOIN section_fee_rates sr ON sr.academic_year_id=? AND sr.section_id=s.id WHERE s.id=?');
                $rates->execute([$row['academic_year_id'],$row['academic_year_id'],$row['section_id']]);
                $rate = $rates->fetch() ?: [];
                foreach (['admission_minor'=>'Admission fee','annual_minor'=>'Annual fee','tuition_minor'=>'Tuition fee','security_minor'=>'Security fee'] as $field=>$label) {
                    if (!empty($rate[$field])) $suggested[] = ['label'=>$label,'amount_minor'=>$rate[$field]];
                }
            }
            Http::json(['challan' => $this->feePresentation($row), 'payments' => $ledger, 'suggested_items'=>$suggested]);
        }
        if ($method === 'GET' && count($parts) === 4 && $parts[2] === 'receipt') {
            $this->downloadReceipt('admission',$id,$this->positiveId($parts[3],'Payment'));
        }
        if ($method === 'POST' && $count === 3) {
            $action = $parts[2];
            if (in_array($action, ['issue', 'payment'], true)) Auth::requireRole('accounts');
            elseif (in_array($action, ['revise', 'enroll'], true)) Auth::requireRole('admission_officer');
            else throw new HttpError(404, 'Challan action was not found.');
            $this->changeAdmissionFee($actor, $id, $action, Http::body());
        }
        throw new HttpError(405, 'Challan method was not found.');
    }

    private function feeCategory(string $label): ?string
    {
        $aliases = ['registration'=>'registration','security'=>'security','annual'=>'annual','resource'=>'annual','tuition'=>'tuition',
            'admission'=>'admission','ict'=>'ict','lms'=>'lms','arrears'=>'arrears','adjustment'=>'adjustment','fine'=>'fine'];
        foreach ($aliases as $word=>$category) if (preg_match('/\b'.$word.'\b/i', $label)) return $category;
        return null;
    }

    private function feePresentation(array $row): array
    {
        $row['challan_number'] = $row['issued_at'] ? 'BMSS-A-' . str_pad((string)$row['id'], 6, '0', STR_PAD_LEFT) : null;
        $row['application_number'] = $row['application_id'] ? $this->applicationNumber((int)$row['application_id']) : null;
        $row['line_items'] = $row['line_items'] ? json_decode($row['line_items'], true, flags: JSON_THROW_ON_ERROR) : [];
        $row['payment_status'] = $row['state'] === 'issued' && (int)$row['paid_minor'] > 0 ? 'partially_paid' : $row['state'];
        $row['overdue'] = $row['state'] === 'issued' && $row['due_on'] < date('Y-m-d');
        $row['balance_minor'] = (int)$row['total_minor'] - (int)$row['paid_minor'];
        $row['registration_balance_minor'] = $row['registration_amount_minor'] === null ? null
            : (int)$row['registration_amount_minor'] - (int)$row['registration_collected_minor'];
        return $row;
    }

    private function admissionFeeQuery(?int $limit = null): PDOStatement
    {
        $status = $_GET['status'] ?? '';
        $term = $this->nullableString($_GET['q'] ?? null, 100);
        $where = match ($status) {
            '' => '1 = 1',
            'awaiting_accounts' => "f.state IN ('requested','revision_requested')",
            'outstanding' => "f.state = 'issued'",
            'paid' => "f.state = 'paid'",
            'ready' => "f.state = 'paid' AND (e.status = 'inactive' OR (e.id IS NULL AND ap.status = 'accepted')) AND y.status = 'active'",
            default => throw new HttpError(422, 'Choose a valid challan status.'),
        };
        $params = [];
        if ($term !== null) {
            $like = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND (COALESCE(st.full_name, ap.full_name) LIKE ? ESCAPE '!' OR st.admission_number LIKE ? ESCAPE '!'
                OR CONCAT('BMSS-A-', LPAD(f.id, GREATEST(6, LENGTH(f.id)), '0')) LIKE ? ESCAPE '!'
                OR CONCAT('APP-', LPAD(ap.id, GREATEST(6, LENGTH(ap.id)), '0')) LIKE ? ESCAPE '!')";
            $params = [$like, $like, $like, $like];
        }
        $query = $this->db->prepare(self::ADMISSION_FEE_COLUMNS .
            " WHERE $where ORDER BY (y.status = 'active') DESC, f.id DESC" . ($limit === null ? '' : ' LIMIT ' . $limit));
        $query->execute($params);
        return $query;
    }

    private function admissionFeeList(): void
    {
        $rows = $this->admissionFeeQuery(101)->fetchAll();
        Http::json(['challans' => array_map($this->feePresentation(...), array_slice($rows, 0, 100)), 'has_more' => count($rows) > 100]);
    }

    private function requestAdmissionFee(array $actor, array $body): void
    {
        $application = isset($body['application_id']) ? $this->positiveId($body['application_id'], 'Application') : null;
        if ($application !== null && isset($body['enrollment_id'])) throw new HttpError(422, 'Choose one admission record.');
        $enrollment = $application === null ? $this->positiveId($body['enrollment_id'] ?? null, 'Enrollment') : null;
        $note = $this->nullableString($body['note'] ?? null, 500);
        $this->db->beginTransaction();
        try {
            $sql = $application !== null
                ? 'SELECT ap.id FROM admission_applications ap JOIN academic_years y ON y.id = ap.academic_year_id
                    WHERE ap.id = ? AND ap.status = "accepted" AND ap.section_id IS NOT NULL AND y.status = "active" FOR UPDATE'
                : 'SELECT e.id FROM student_enrollments e JOIN academic_years y ON y.id = e.academic_year_id
                    WHERE e.id = ? AND e.status IN ("active","inactive") AND y.status = "active" FOR UPDATE';
            $find = $this->db->prepare($sql);
            $find->execute([$application ?? $enrollment]);
            if (!$find->fetchColumn()) throw new HttpError(422, 'Choose an accepted application with a section, or an existing enrollment, in the active academic year.');
            $this->db->prepare('INSERT INTO admission_fee_challans (enrollment_id, application_id, requested_by, request_note) VALUES (?, ?, ?, ?)')
                ->execute([$enrollment, $application, $actor['id'], $note]);
            $id = (int)$this->db->lastInsertId();
            $this->writeAudit($actor, 'admission_fee_requested', 'admission_fee_challan', (string)$id);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000') {
                throw new HttpError(409, 'An admission challan already exists for this record.');
            }
            throw $error;
        }
        Http::json(['id' => $id], 201);
    }

    private function feeMinor(mixed $amount): int
    {
        if (is_string($amount) && str_starts_with($amount, '.')) $amount = '0' . $amount;
        if (!is_string($amount) || !preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D', $amount, $parts)) {
            throw new HttpError(422, 'Enter amounts in rupees with up to two decimal places.');
        }
        $minor = (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
        if ($minor <= 0) throw new HttpError(422, 'Fee and payment amounts must be positive.');
        return $minor;
    }

    private function changeAdmissionFee(array $actor, int $id, string $action, array $body): void
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT * FROM admission_fee_challans WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $row = $lock->fetch();
            if (!$row) throw new HttpError(404, 'Challan was not found.');
            match ($action) {
                'issue' => $this->issueAdmissionFee($actor, $row, $body),
                'payment' => $this->verifyAdmissionPayment($actor, $row, $body),
                'revise' => $this->reviseAdmissionFee($row, $body),
                'enroll' => $this->confirmPaidAdmission($actor, $row),
            };
            $this->writeAudit($actor, 'admission_fee_' . $action, 'admission_fee_challan', (string)$id);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000' && $action === 'payment') {
                throw new HttpError(409, 'That payment reference has already been recorded for this challan.');
            }
            throw $error;
        }
        Http::json(['success' => true]);
    }

    private function issueAdmissionFee(array $actor, array $row, array $body): void
    {
        if (!in_array($row['state'], ['requested', 'revision_requested'], true) || (int)$row['paid_minor'] > 0) {
            throw new HttpError(409, 'This challan is not waiting to be issued.');
        }
        $due = $this->nullableDate($body['due_on'] ?? null);
        if ($due === null || $due < date('Y-m-d')) throw new HttpError(422, 'Choose a due date of today or later.');
        $input = $body['items'] ?? null;
        if (!is_array($input) || count($input) > 10) throw new HttpError(422, 'Enter valid fee amounts.');
        $items = [];
        $seen = [];
        $labels = ['registration'=>'Registration fee balance','admission'=>'Admission fee','annual'=>'Annual fee','tuition'=>'Tuition fee','security'=>'Security fee',
            'ict'=>'ICT fee','lms'=>'LMS charges','arrears'=>'Arrears','adjustment'=>'Adjustment','fine'=>'Fine'];
        $permitted = $this->voucherChargeSettings($this->voucherPeriod(substr($due, 0, 7)));
        $oldItems = $row['line_items'] ? json_decode($row['line_items'], true, flags: JSON_THROW_ON_ERROR) : [];
        foreach ($input as $item) {
            if (!is_array($item)) throw new HttpError(422, 'Invalid fee item.');
            $label = $this->nullableString($item['label'] ?? null, 100);
            $allowed = ['registration','registration fee','registration fee balance','admission','admission fee','annual','annual fee','annual resource fee','annual resource charge','tuition','tuition fee','security','security fee','refundable security','ict','ict fee','lms','lms charges','arrears','adjustment','fine'];
            if ($label === null || !in_array(mb_strtolower(trim($label)), $allowed, true)) throw new HttpError(422, 'Only registration, admission, annual, tuition and security fees can be entered.');
            $category = $this->feeCategory($label);
            if (isset($seen[$category])) throw new HttpError(422, 'Enter each fee only once.');
            $seen[$category] = true;
            $amount = $category === 'adjustment' ? $this->monthlyMinor($item['amount'] ?? null, true) : $this->feeMinor($item['amount'] ?? null);
            if ($amount === 0) throw new HttpError(422, 'Enter a non-zero fee amount.');
            if (array_key_exists($category, $permitted) && !$permitted[$category]) {
                $oldAmount = 0;
                foreach ($oldItems as $oldItem) if ($this->feeCategory($oldItem['label']) === $category) $oldAmount += (int)$oldItem['amount_minor'];
                if ($row['state'] !== 'revision_requested' || $oldAmount !== $amount) throw new HttpError(403, 'This charge is not enabled for the challan month.');
            }
            $items[] = ['label' => $labels[$category], 'amount_minor' => $amount];
        }
        if ($row['state'] === 'revision_requested' && $row['line_items']) {
            foreach ($oldItems as $oldItem) {
                $category = $this->feeCategory($oldItem['label']);
                if (!isset($labels[$category]) || (isset($permitted[$category]) && !$permitted[$category] && !isset($seen[$category]))) $items[] = $oldItem;
            }
        }
        if ($row['application_id']) {
            $registration = $this->db->prepare('SELECT registration_method,registration_amount_minor,registration_collected_minor FROM admission_applications WHERE id=?');
            $registration->execute([$row['application_id']]);
            $record = $registration->fetch();
            $included = 0;
            foreach ($items as $item) {
                if (str_contains(mb_strtolower($item['label']), 'registration')) $included += $item['amount_minor'];
            }
            if ($record['registration_method'] !== null) {
                $collected = $record['registration_collected_minor'] === null
                    ? (in_array($record['registration_method'], ['office', 'bank_transfer'], true) ? (int)$record['registration_amount_minor'] : 0)
                    : (int)$record['registration_collected_minor'];
                $balance = (int)$record['registration_amount_minor'] - $collected;
                if ($balance < 0 || ($included && $included !== $balance)) throw new HttpError(422, 'The registration line must match the remaining registration balance.');
                if ($balance > 0 && !$included) {
                    if (count($items) >= 15) throw new HttpError(422, 'Leave room for the registration balance item.');
                    $items[] = ['label' => 'Registration fee balance', 'amount_minor' => $balance];
                }
            }
        }
        $total = array_sum(array_column($items, 'amount_minor'));
        if ($total <= 0) throw new HttpError(422, 'Enter at least one fee amount.');
        if ($total > 999_999_999) throw new HttpError(422, 'The challan total exceeds PKR 9,999,999.99.');
        $categories = array_map(fn($item) => $this->feeCategory($item['label']), $items);
        $period = in_array('tuition',$categories,true)
            ? $this->voucherPeriod(($body['tuition_month'] ?? '') ?: substr($due,0,7)) : null;
        $linked = $this->db->prepare('SELECT COALESCE(e.student_id,a.student_id) AS student_id,
            COALESCE(e.academic_year_id,a.academic_year_id) AS academic_year_id FROM admission_fee_challans f
            LEFT JOIN student_enrollments e ON e.id=f.enrollment_id LEFT JOIN admission_applications a ON a.id=f.application_id WHERE f.id=?');
        $linked->execute([$row['id']]);
        $student = $linked->fetch();
        if ($student && $student['student_id']!==null) {
            $this->db->prepare('SELECT id FROM students WHERE id=? FOR UPDATE')->execute([$student['student_id']]);
            $claim = $this->db->prepare('SELECT student_id FROM student_fee_claims WHERE student_id=? AND charge_key=? FOR UPDATE');
            $schedule = $this->db->prepare('SELECT id FROM student_fee_installment_plans WHERE student_id=? AND charge_key=? FOR UPDATE');
            foreach ($categories as $category) {
                $key=match($category) {
                    'registration','admission','security'=>$category,
                    'annual'=>'annual:'.$student['academic_year_id'],
                    'tuition'=>'tuition:'.$period,
                    'ict','lms'=>$category.':'.($period ?? $this->voucherPeriod(substr($due,0,7))),
                    default=>null,
                };
                if ($key===null) continue;
                $claim->execute([$student['student_id'],$key]);
                if ($claim->fetchColumn()) throw new HttpError(409,'A charge on this challan is already recorded in the Student Fee Register. Review the fee lines.');
                $schedule->execute([$student['student_id'],$key]);
                if ($schedule->fetchColumn()) throw new HttpError(409,'A charge on this challan is already scheduled in the Student Fee Register. Review the fee lines.');
            }
        }
        $this->db->prepare('UPDATE admission_fee_challans SET state = "issued", issued_by = ?, issued_at = CURRENT_TIMESTAMP,
            due_on = ?, line_items = ?, total_minor = ?, consumer_number=?, bill_number=?, tuition_period=?, revision_number = revision_number + 1 WHERE id = ?')
            ->execute([$actor['id'], $due, json_encode($items, JSON_THROW_ON_ERROR), $total,
                $this->nullableString($body['consumer_number'] ?? null,80), $this->nullableString($body['bill_number'] ?? null,100), $period,$row['id']]);
    }

    private function verifyAdmissionPayment(array $actor, array $row, array $body): void
    {
        if ($row['state'] !== 'issued') throw new HttpError(409, 'Only an issued challan with a balance can receive payments.');
        $amount = $this->feeMinor($body['amount'] ?? null);
        $paid = (int)$row['paid_minor'] + $amount;
        if ($paid > (int)$row['total_minor']) throw new HttpError(422, 'The payment is larger than the outstanding balance.');
        $reference = $this->nullableString($body['reference'] ?? null, 100);
        $date = $this->nullableDate($body['paid_on'] ?? null);
        if ($reference === null || $date === null || $date > date('Y-m-d')) {
            throw new HttpError(422, 'Enter the payment reference and a payment date up to today.');
        }
        $method = $body['method'] ?? 'bank_receipt';
        if (!in_array($method, ['one_bill','bank_receipt','bank_transfer'], true)) throw new HttpError(422, 'Choose a valid payment source.');
        $evidence = $this->receiptEvidence($body);
        if ($method === 'one_bill') $this->claimOneBillPayment($actor, 'admission', (int)$row['id'], $reference);
        $this->db->prepare('INSERT INTO admission_fee_payments (challan_id, amount_minor, payment_reference, paid_on, verified_by, method,evidence_mime,evidence_blob)
            VALUES (?,?,?,?,?,?,?,?)')->execute([$row['id'], $amount, $reference, $date, $actor['id'],$method,...$evidence]);
        $this->db->prepare('UPDATE admission_fee_challans SET paid_minor = ?, state = ? WHERE id = ?')
            ->execute([$paid, $paid === (int)$row['total_minor'] ? 'paid' : 'issued', $row['id']]);
    }

    private function reviseAdmissionFee(array $row, array $body): void
    {
        if ($row['state'] !== 'issued' || (int)$row['paid_minor'] > 0) {
            throw new HttpError(409, 'A revision can be requested for an issued challan before payments are recorded.');
        }
        $note = $this->nullableString($body['note'] ?? null, 500);
        if ($note === null) throw new HttpError(422, 'Describe what Accounts should correct.');
        $this->db->prepare('UPDATE admission_fee_challans SET state = "revision_requested", revision_note = ? WHERE id = ?')
            ->execute([$note, $row['id']]);
    }

    private function confirmPaidAdmission(array $actor, array $row): void
    {
        if ($row['state'] !== 'paid') throw new HttpError(409, 'Accounts must clear the challan before enrollment is confirmed here.');
        $query = $this->db->prepare('SELECT e.* FROM student_enrollments e JOIN academic_years y ON y.id = e.academic_year_id
            JOIN sections s ON s.id = e.section_id AND s.is_active = 1 JOIN classes c ON c.id = s.class_id AND c.is_active = 1
            WHERE e.id = ? AND e.status = "inactive" AND y.status = "active" FOR UPDATE');
        $query->execute([$row['enrollment_id']]);
        $old = $query->fetch();
        if (!$old) throw new HttpError(409, 'Only an inactive enrollment in an active section and year can be confirmed.');
        $start = $old['starts_on'] ?? date('Y-m-d');
        $this->db->prepare('UPDATE student_enrollments SET status = "active", starts_on = ?, ends_on = NULL WHERE id = ?')
            ->execute([$start, $old['id']]);
        $this->db->prepare('INSERT INTO student_enrollment_history (enrollment_id, student_id, academic_year_id, old_section_id,
            new_section_id, old_status, new_status, old_starts_on, new_starts_on, old_ends_on, new_ends_on, reason, changed_by)
            VALUES (?, ?, ?, ?, ?, "inactive", "active", ?, ?, ?, NULL, ?, ?)')
            ->execute([$old['id'], $old['student_id'], $old['academic_year_id'], $old['section_id'], $old['section_id'],
                $old['starts_on'], $start, $old['ends_on'], 'Admission fee cleared by Accounts.', $actor['id']]);
        $this->writeAudit($actor, 'student_updated', 'student', (string)$old['student_id'],
            ['before' => ['status' => 'inactive'], 'after' => ['status' => 'active']]);
    }
}
