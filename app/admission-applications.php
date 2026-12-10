<?php
declare(strict_types=1);

trait AdmissionApplications
{
    private const APPLICATION_STATES = ['inquiry','applied','review','accepted','waitlisted','closed'];
    private const APPLICATION_DOCUMENTS = ['School leaving certificate', 'Recent result sheet', 'B-Form — attested copy',
        'Father’s CNIC — attested copy', 'Mother’s CNIC — attested copy', 'Passport-size photographs'];
    private const REGISTRATION_PROOF_MATCH = "p.payment_signature=SHA2(CONCAT_WS('|',COALESCE(ap.registration_method,''),COALESCE(ap.registration_amount_minor,0),COALESCE(ap.registration_collected_minor,0),COALESCE(ap.registration_reference,'')),256)";

    private function registrationProofSignature(array $row): string
    {
        return hash('sha256', implode('|', [$row['registration_method'] ?? '', $row['registration_amount_minor'] ?? 0,
            $row['registration_collected_minor'] ?? 0, $row['registration_reference'] ?? '']));
    }

    private function registrationProof(array $row, array $body, array $actor): void
    {
        if (!in_array($row['registration_method'], ['office','bank_transfer'], true)) throw new HttpError(422, 'Record a cash or bank-transfer registration payment first.');
        [$mime,$bytes] = $this->receiptEvidence($body);
        if (!$bytes || strlen($bytes) > 3*1024*1024 || ($mime !== 'application/pdf' && !@getimagesizefromstring($bytes))) throw new HttpError(422, 'Choose valid JPG, PNG or PDF payment proof up to 3 MB.');
        $this->db->prepare('INSERT INTO admission_registration_proofs(application_id,payment_signature,evidence_mime,evidence_blob,uploaded_by) VALUES (?,?,?,?,?)')
            ->execute([$row['id'],$this->registrationProofSignature($row),$mime,$bytes,$actor['id']]);
        $this->writeAudit($actor, 'registration_proof_uploaded', 'admission_application', (string)$row['id']);
    }

    private function applicationNumber(int $id): string
    {
        return 'APP-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    }

    private function admissionApplications(string $method, array $parts): void
    {
        $actor = Auth::requireRole('admission_officer');
        if ($method === 'GET' && count($parts) === 1) {
            $query = $this->db->query('SELECT ap.id, ap.full_name, ap.contact_name, ap.contact_phone, ap.status, ap.section_id, ap.profile,
                ap.registration_method, EXISTS(SELECT 1 FROM admission_registration_proofs p WHERE p.application_id=ap.id AND '.self::REGISTRATION_PROOF_MATCH.') AS has_registration_proof,
                ap.student_id, ap.updated_at, y.name AS academic_year, c.name AS class_name, s.name AS section_name,
                f.id AS challan_id, f.state AS fee_state,
                (SELECT COUNT(*) FROM admission_application_documents d WHERE d.application_id=ap.id AND d.is_required AND d.state <> "verified") AS missing_documents
                FROM admission_applications ap JOIN academic_years y ON y.id=ap.academic_year_id
                LEFT JOIN sections s ON s.id=ap.section_id LEFT JOIN classes c ON c.id=s.class_id
                LEFT JOIN admission_fee_challans f ON f.application_id=ap.id ORDER BY ap.updated_at DESC,ap.id DESC');
            $rows = $query->fetchAll();
            foreach ($rows as &$row) {
                $row['application_number'] = $this->applicationNumber((int)$row['id']);
                $row['intake'] = json_decode($row['profile'], true, flags: JSON_THROW_ON_ERROR)['intake'] ?? [];
                unset($row['profile']);
            }
            unset($row);
            Http::json(['applications' => $rows, 'active_year' => $this->activeYear()]);
        }
        if ($method === 'POST' && count($parts) === 1) $this->saveAdmissionApplication($actor, null, Http::body());
        $id = $this->positiveId($parts[1] ?? null, 'Application');
        if (count($parts) === 3 && $parts[2] === 'registration-proof') {
            if ($method === 'GET') {
                $query=$this->db->prepare('SELECT p.evidence_mime,p.evidence_blob FROM admission_registration_proofs p JOIN admission_applications ap ON ap.id=p.application_id WHERE ap.id=? AND '.self::REGISTRATION_PROOF_MATCH.' ORDER BY p.id DESC LIMIT 1');
                $query->execute([$id]);$proof=$query->fetch();
                if (!$proof) throw new HttpError(404, 'Payment proof has not been attached for this payment.');
                header('Content-Type: '.$proof['evidence_mime']);header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
                header('Content-Disposition: inline; filename="registration-proof-'.$id.'.'.($proof['evidence_mime']==='application/pdf'?'pdf':($proof['evidence_mime']==='image/png'?'png':'jpg')).'"');
                echo $proof['evidence_blob'];exit;
            }
            if ($method === 'PUT') {
                $body=Http::body();$this->db->beginTransaction();
                try {
                    $query=$this->db->prepare('SELECT * FROM admission_applications WHERE id=? FOR UPDATE');$query->execute([$id]);$row=$query->fetch();
                    if (!$row) throw new HttpError(404, 'Application was not found.');
                    $this->registrationProof($row,$body,$actor);$this->db->commit();
                } catch (Throwable $error) {$this->db->rollBack();throw $error;}
                Http::json(['success'=>true]);
            }
        }
        if ($method === 'GET' && count($parts) === 2) {
            $query = $this->db->prepare('SELECT ap.*, y.name AS academic_year, y.status AS year_status
                FROM admission_applications ap JOIN academic_years y ON y.id=ap.academic_year_id WHERE ap.id=?');
            $query->execute([$id]);
            $row = $query->fetch();
            if (!$row) throw new HttpError(404, 'Application was not found.');
            $row['profile'] = json_decode($row['profile'], true, flags: JSON_THROW_ON_ERROR);
            $proof=$this->db->prepare('SELECT id,evidence_mime,created_at FROM admission_registration_proofs WHERE application_id=? AND payment_signature=? ORDER BY id DESC LIMIT 1');
            $proof->execute([$id,$this->registrationProofSignature($row)]);
            $row['registration_proof']=$proof->fetch() ?: null;
            $row['application_number'] = $this->applicationNumber($id);
            $documents = $this->db->prepare('SELECT d.title, d.is_required, d.state, d.verified_at, u.display_name AS verified_by_name
                FROM admission_application_documents d LEFT JOIN users u ON u.id=d.verified_by WHERE d.application_id=? ORDER BY d.id');
            $documents->execute([$id]);
            $fee = $this->db->prepare(self::ADMISSION_FEE_COLUMNS . ' WHERE f.application_id=?');
            $fee->execute([$id]);
            $feeRow = $fee->fetch();
            Http::json(['application' => $row, 'documents' => $documents->fetchAll(),
                'challan' => $feeRow ? $this->feePresentation($feeRow) : null]);
        }
        if ($method === 'PUT' && count($parts) === 2) $this->saveAdmissionApplication($actor, $id, Http::body());
        if ($method === 'PUT' && count($parts) === 3 && $parts[2] === 'documents') {
            $docs = Http::body()['documents'] ?? null;
            if (!is_array($docs) || count($docs) > 30) throw new HttpError(422, 'Use up to 30 checklist items.');
            $this->db->beginTransaction();
            try {
                $find = $this->db->prepare('SELECT id FROM admission_applications WHERE id=? AND status="enrolled" FOR UPDATE');
                $find->execute([$id]);
                if (!$find->fetchColumn()) throw new HttpError(409, 'Save documents with the open application.');
                $this->saveApplicationDocuments($actor, $id, $docs);
                $this->db->prepare('UPDATE admission_applications SET provisional_until=NULL, provisional_reason=NULL
                    WHERE id=? AND NOT EXISTS (SELECT 1 FROM admission_application_documents WHERE application_id=? AND is_required AND state <> "verified")')
                    ->execute([$id,$id]);
                $this->writeAudit($actor, 'application_documents_updated', 'admission_application', (string)$id);
                $this->db->commit();
            } catch (Throwable $error) {
                $this->db->rollBack();
                throw $error;
            }
            Http::json(['success' => true]);
        }
        if ($method === 'POST' && $parts === ['applications', (string)$id, 'enroll']) {
            $this->enrollApplication($actor, $id, Http::body());
        }
        throw new HttpError(405, 'Application method was not found.');
    }

    private function applicationProfile(array $body): array
    {
        $profile = [
            'date_of_birth' => $this->nullableDate($body['date_of_birth'] ?? null),
            'gender' => $this->nullableString($body['gender'] ?? null, 30),
            'phone' => $this->nullableString($body['phone'] ?? null, 40),
            'family' => [],
            'father_status' => $this->validateParentStatus($body['father_status'] ?? 'alive'),
            'mother_status' => $this->validateParentStatus($body['mother_status'] ?? 'alive'),
        ];
        foreach (self::FAMILY_FIELDS as $key => $length) {
            $value = $body['family'][$key] ?? null;
            $profile['family'][$key] = str_ends_with($key, '_email') ? $this->profileEmail($value) : $this->nullableString($value, $length);
        }
        $visit = $this->nullableDate($body['visited_on'] ?? null) ?? date('Y-m-d');
        if ($visit > date('Y-m-d')) throw new HttpError(422, 'The visit date cannot be in the future.');
        $type = $body['contact_type'] ?? null;
        if ($type !== null && !in_array($type, ['mother','father','legal_guardian'], true)) throw new HttpError(422, 'Select mother, father or legal guardian as the primary contact.');
        if (in_array($type, ['father','mother'], true) && $profile[$type.'_status'] !== 'alive') throw new HttpError(422, 'An unavailable parent cannot be the primary contact.');
        $relationship = $this->nullableString($body['contact_relationship'] ?? null, 80);
        if ($type && (!$this->nullableString($body['contact_name'] ?? null, 180) || !$this->nullableString($body['contact_phone'] ?? null, 40))) {
            throw new HttpError(422, 'Enter the primary contact’s name and phone number.');
        }
        if ($type === 'legal_guardian' && !$relationship) throw new HttpError(422, 'Enter the legal guardian’s relationship to the child.');
        $age = $body['age_at_visit'] ?? '';
        if ($age !== '' && $age !== null && (!is_scalar($age) || !is_numeric($age) || !is_finite((float)$age) || (float)$age < 0 || (float)$age > 25)) {
            throw new HttpError(422, 'Enter an age between 0 and 25 years.');
        }
        if ($profile['date_of_birth']) {
            if ($profile['date_of_birth'] > $visit) throw new HttpError(422, 'The date of birth must be on or before the visit date.');
            $difference = (new DateTimeImmutable($profile['date_of_birth']))->diff(new DateTimeImmutable($visit));
            $age = $difference->y + $difference->m / 12 + $difference->d / 365.2425;
            if ($age > 25) throw new HttpError(422, 'Check the child’s date of birth.');
        }
        $testStatus = $body['test_status'] ?? 'awaiting';
        $result = $body['test_result'] ?? 'awaiting';
        if (!in_array($testStatus, ['awaiting','done'], true) || !in_array($result, ['awaiting','passed','failed'], true)) throw new HttpError(422, 'Select a valid test status and result.');
        if ($testStatus !== 'done' && $result !== 'awaiting') throw new HttpError(422, 'Mark the test as done before recording its result.');
        $time = $this->nullableString($body['test_time'] ?? null, 5);
        if ($time !== null && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time)) throw new HttpError(422, 'Enter a valid test time.');
        $testDate = $this->nullableDate($body['test_on'] ?? null);
        if ($time && !$testDate) throw new HttpError(422, 'Select a test date with the test time.');
        if ($testDate && $testDate < $visit) throw new HttpError(422, 'The test date cannot be before the visit date.');
        $profile['intake'] = ['visited_on'=>$visit, 'contact_type'=>$type, 'contact_relationship'=>$type === 'legal_guardian' ? $relationship : null,
            'age_at_visit'=>$age === '' || $age === null ? null : round((float)$age, 1),
            'previous_school'=>$this->nullableString($body['previous_school'] ?? null, 180),
            'residence'=>$this->nullableString($body['residence'] ?? null, 300), 'test_on'=>$testDate, 'test_time'=>$time,
            'test_status'=>$testStatus, 'test_result'=>$result, 'intake_notes'=>$this->nullableString($body['intake_notes'] ?? null, 2000)];
        if ($type) {
            $prefix = $type === 'legal_guardian' ? 'guardian' : $type;
            $profile['family'][$prefix.'_name'] = trim($body['contact_name']);
            $profile['family'][$prefix.'_phone'] = trim($body['contact_phone']);
            if ($prefix === 'guardian') $profile['family']['guardian_relationship'] = $relationship;
        }
        if ($profile['intake']['residence']) $profile['family']['home_address'] = $profile['intake']['residence'];
        $unavailable = $profile['father_status'] !== 'alive' || $profile['mother_status'] !== 'alive';
        $required = [];
        if ($unavailable) {
            foreach (['father','mother'] as $parent) if ($profile[$parent.'_status'] === 'alive') {
                $required = [...$required, $parent.'_name', $parent.'_phone'];
            }
        }
        if ($unavailable || $type === 'legal_guardian') $required = [...$required, 'guardian_name', 'guardian_phone', 'guardian_relationship'];
        foreach ($required as $field) if (!$profile['family'][$field]) throw new HttpError(422, 'Complete the available parent and guardian details in Family and emergency contacts.');
        return $profile;
    }

    private function saveAdmissionApplication(array $actor, ?int $id, array $body): void
    {
        $name = $this->nullableString($body['full_name'] ?? null, 180);
        $status = $body['status'] ?? 'inquiry';
        if (!$name || !in_array($status, self::APPLICATION_STATES, true)) throw new HttpError(422, 'Enter the student name and a valid application status.');
        $contactName = $this->nullableString($body['contact_name'] ?? null, 180);
        $contactPhone = $this->nullableString($body['contact_phone'] ?? null, 40);
        $section = ($body['section_id'] ?? '') === '' || ($body['section_id'] ?? null) === null ? null
            : $this->positiveId($body['section_id'], 'Section');
        if ($status === 'accepted' && $section === null) throw new HttpError(422, 'Select a class and section before accepting an application.');
        if ($section !== null) {
            $check = $this->db->prepare('SELECT s.id FROM sections s JOIN classes c ON c.id=s.class_id AND c.is_active WHERE s.id=? AND s.is_active');
            $check->execute([$section]);
            if (!$check->fetchColumn()) throw new HttpError(422, 'Select an active class and section.');
        }
        $registration = $body['registration_method'] ?? '';
        $reference = $this->nullableString($body['registration_reference'] ?? null, 100);
        if (!in_array($registration, ['', 'office', 'bank_transfer', 'on_challan'], true)) throw new HttpError(422, 'Select how registration is handled.');
        $amount = $registration !== '' ? $this->feeMinor($body['registration_amount'] ?? '') : null;
        $collected = null;
        if ($registration === 'on_challan') $collected = 0;
        if (in_array($registration, ['office', 'bank_transfer'], true)) {
            $collected = array_key_exists('registration_collected', $body)
                ? $this->feeMinor($body['registration_collected']) : $amount;
            if ($collected > $amount) throw new HttpError(422, 'The collected registration amount cannot exceed the total fee.');
        }
        if (in_array($registration, ['office','bank_transfer'], true) && !$reference) throw new HttpError(422, 'Enter the registration receipt or transfer reference.');
        if (!in_array($registration, ['office','bank_transfer'], true)) $reference = null;
        $profile = $this->applicationProfile($body);
        $docs = $body['documents'] ?? null;
        if ($id === null && $docs === null) $docs = array_map(static fn($title) => ['title'=>$title, 'state'=>'missing', 'is_required'=>true], self::APPLICATION_DOCUMENTS);
        if ($docs !== null && (!is_array($docs) || count($docs) > 30)) throw new HttpError(422, 'Use up to 30 checklist items.');
        $this->db->beginTransaction();
        try {
            $year = $this->db->query('SELECT id FROM academic_years WHERE status="active" FOR UPDATE')->fetchColumn();
            if (!$year) throw new HttpError(422, 'Set an active academic year before accepting applications.');
            if ($id === null) {
                $this->db->prepare('INSERT INTO admission_applications (academic_year_id,section_id,full_name,contact_name,contact_phone,status,profile,
                    registration_method,registration_amount_minor,registration_collected_minor,registration_reference,registration_recorded_by,created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$year,$section,$name,$contactName,$contactPhone,$status,
                    json_encode($profile, JSON_THROW_ON_ERROR), $registration ?: null,$amount,$collected,$reference,$registration ? $actor['id'] : null,$actor['id']]);
                $id = (int)$this->db->lastInsertId();
                $action = 'application_created';
            } else {
                $lock = $this->db->prepare('SELECT * FROM admission_applications WHERE id=? FOR UPDATE');
                $lock->execute([$id]);
                $old = $lock->fetch();
                if (!$old) throw new HttpError(404, 'Application was not found.');
                if ($old['status'] === 'enrolled' || (int)$old['academic_year_id'] !== (int)$year) {
                    throw new HttpError(409, 'Only open applications in the active year can be edited.');
                }
                $fee = $this->db->prepare('SELECT 1 FROM admission_fee_challans WHERE application_id=?');
                $fee->execute([$id]);
                $oldCollected = $old['registration_collected_minor'] === null
                    ? (in_array($old['registration_method'], ['office', 'bank_transfer'], true) ? (int)$old['registration_amount_minor'] : ($old['registration_method'] === 'on_challan' ? 0 : null))
                    : (int)$old['registration_collected_minor'];
                if ($fee->fetchColumn() && ($section !== ($old['section_id'] === null ? null : (int)$old['section_id'])
                    || $status !== $old['status'] || ($registration ?: null) !== $old['registration_method']
                    || $amount !== ($old['registration_amount_minor'] === null ? null : (int)$old['registration_amount_minor']) || $collected !== $oldCollected)) {
                    throw new HttpError(409, 'Placement, status and the registration charge are locked after a challan is requested.');
                }
                $recordedBy = $old['registration_recorded_by'];
                if (($registration ?: null) !== $old['registration_method'] || $amount !== ($old['registration_amount_minor'] === null ? null : (int)$old['registration_amount_minor']) || $collected !== $oldCollected
                    || $reference !== $old['registration_reference']) $recordedBy = $registration ? $actor['id'] : null;
                $this->db->prepare('UPDATE admission_applications SET section_id=?,full_name=?,contact_name=?,contact_phone=?,status=?,profile=?,
                    registration_method=?,registration_amount_minor=?,registration_collected_minor=?,registration_reference=?,registration_recorded_by=? WHERE id=?')
                    ->execute([$section,$name,$contactName,$contactPhone,$status,json_encode($profile, JSON_THROW_ON_ERROR),
                        $registration ?: null,$amount,$collected,$reference,$recordedBy,$id]);
                $action = 'application_updated';
            }
            if ($docs !== null) $this->saveApplicationDocuments($actor, $id, $docs);
            $payment=['id'=>$id,'registration_method'=>$registration,'registration_amount_minor'=>$amount,'registration_collected_minor'=>$collected,'registration_reference'=>$reference];
            if (!empty($body['evidence'])) $this->registrationProof($payment,$body,$actor);
            if ($registration === 'bank_transfer') {
                $proof=$this->db->prepare('SELECT 1 FROM admission_registration_proofs WHERE application_id=? AND payment_signature=? LIMIT 1');
                $proof->execute([$id,$this->registrationProofSignature($payment)]);
                if (!$proof->fetchColumn()) throw new HttpError(422, 'Attach payment proof for the registration bank transfer.');
            }
            $this->writeAudit($actor, $action, 'admission_application', (string)$id, ['status' => $status]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        Http::json(['id' => $id], $action === 'application_created' ? 201 : 200);
    }

    private function saveApplicationDocuments(array $actor, int $id, array $docs): void
    {
        $existing = $this->db->prepare('SELECT title, state, verified_at, verified_by FROM admission_application_documents WHERE application_id=?');
        $existing->execute([$id]);
        $prior = array_column($existing->fetchAll(), null, 'title');
        $normalized = [];
        foreach ($docs as $doc) {
            if (!is_array($doc)) throw new HttpError(422, 'Invalid document item.');
            $title = $this->nullableString($doc['title'] ?? null, 120);
            $state = $doc['state'] ?? 'missing';
            if (!$title || isset($normalized[mb_strtolower($title)]) || !in_array($state, ['missing','received','verified'], true)) {
                throw new HttpError(422, 'Use unique document names and valid checklist statuses.');
            }
            $old = $prior[$title] ?? null;
            $normalized[mb_strtolower($title)] = [$id,$title,$this->booleanValue($doc['is_required'] ?? false, 'Required'),$state,
                $state === 'verified' ? ($old['verified_by'] ?? $actor['id']) : null,
                $state === 'verified' ? ($old['verified_at'] ?? date('Y-m-d H:i:s')) : null];
        }
        $this->db->prepare('DELETE FROM admission_application_documents WHERE application_id=?')->execute([$id]);
        $insert = $this->db->prepare('INSERT INTO admission_application_documents (application_id,title,is_required,state,verified_by,verified_at) VALUES (?,?,?,?,?,?)');
        foreach ($normalized as $record) $insert->execute($record);
    }

    private function enrollApplication(array $actor, int $id, array $body): void
    {
        $number = $this->nullableString($body['admission_number'] ?? null, 80);
        if ($number === null) throw new HttpError(422, 'Enter an admission number.');
        $until = $this->nullableDate($body['provisional_until'] ?? null);
        $reason = $this->nullableString($body['provisional_reason'] ?? null, 500);
        $this->db->beginTransaction();
        try {
            $year = $this->db->query('SELECT id FROM academic_years WHERE status="active" FOR UPDATE')->fetchColumn();
            $lock = $this->db->prepare('SELECT * FROM admission_applications WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $app = $lock->fetch();
            if (!$app || $app['status'] !== 'accepted' || !$app['section_id'] || (int)$app['academic_year_id'] !== (int)$year) {
                throw new HttpError(409, 'Accept the application and confirm its placement in the active year first.');
            }
            $this->validateStudent(['admission_number' => $number, 'full_name' => $app['full_name'], 'section_id' => $app['section_id']]);
            $fee = $this->db->prepare('SELECT id, state FROM admission_fee_challans WHERE application_id=? FOR UPDATE');
            $fee->execute([$id]);
            $challan = $fee->fetch();
            if (!$challan || $challan['state'] !== 'paid') throw new HttpError(409, 'Accounts must clear the first challan before enrollment.');
            $missing = $this->db->prepare('SELECT COUNT(*) FROM admission_application_documents WHERE application_id=? AND is_required AND state <> "verified"');
            $missing->execute([$id]);
            if ((int)$missing->fetchColumn() > 0 && (!$until || $until < date('Y-m-d') || !$reason)) {
                throw new HttpError(422, 'Verify required documents or enter a provisional deadline and reason.');
            }
            if (($until !== null || $reason !== null) && (!$until || $until < date('Y-m-d') || !$reason)) {
                throw new HttpError(422, 'Provisional enrollment requires a deadline of today or later and a reason.');
            }
            $profile = json_decode($app['profile'], true, flags: JSON_THROW_ON_ERROR);
            $this->db->prepare('INSERT INTO students (admission_number,full_name,phone,date_of_birth,gender,guardian_name,guardian_phone,father_status,mother_status) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$number,$app['full_name'],$profile['phone'],$profile['date_of_birth'],$profile['gender'],
                    ($profile['family']['guardian_name'] ?? null) ?: $app['contact_name'], ($profile['family']['guardian_phone'] ?? null) ?: $app['contact_phone'],
                    $profile['father_status'] ?? 'alive', $profile['mother_status'] ?? 'alive']);
            $student = (int)$this->db->lastInsertId();
            $this->saveStudentFamily($student, $profile);
            $this->db->prepare('INSERT INTO student_admission_number_history (admission_number,student_id) VALUES (?,?)')->execute([$number,$student]);
            $this->db->prepare('INSERT INTO student_enrollments (student_id,academic_year_id,section_id,status,starts_on) VALUES (?,?,?,"active",?)')
                ->execute([$student,$year,$app['section_id'],date('Y-m-d')]);
            $enrollment = (int)$this->db->lastInsertId();
            $this->db->prepare('UPDATE admission_fee_challans SET enrollment_id=? WHERE id=?')->execute([$enrollment,$challan['id']]);
            $this->db->prepare('UPDATE admission_applications SET status="enrolled",student_id=?,provisional_until=?,provisional_reason=? WHERE id=?')
                ->execute([$student,$until,$reason,$id]);
            $this->writeAudit($actor, 'student_created', 'student', (string)$student, ['application_id' => $id, 'provisional' => $until !== null]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && $error->getCode() === '23000') throw new HttpError(409, 'The admission number is already in use.');
            throw $error;
        }
        Http::json(['student_id' => $student], 201);
    }
}
