<?php
declare(strict_types=1);
require_once __DIR__ . '/profile-photo.php';

trait PersonnelController
{
    private const FAMILY_FIELDS = [
        'father_name' => 180, 'father_cnic' => 15, 'father_phone' => 40, 'father_occupation' => 150, 'father_email' => 254,
        'mother_name' => 180, 'mother_cnic' => 15, 'mother_phone' => 40, 'mother_occupation' => 150, 'mother_email' => 254,
        'emergency_name_1' => 180, 'emergency_cnic_1' => 15, 'emergency_relationship_1' => 80, 'emergency_phone_1' => 40,
        'home_address' => 300,
        'guardian_name' => 180, 'guardian_cnic' => 15, 'guardian_phone' => 40, 'guardian_relationship' => 80, 'guardian_court_order' => 255,
    ];

    private function studentManagementSetup(): void
    {
        $years = $this->db->query('SELECT id, name, status FROM academic_years WHERE status <> "planned" ORDER BY id DESC')->fetchAll();
        $classes = $this->db->query('SELECT id, name, is_active FROM classes ORDER BY sort_order, name')->fetchAll();
        $sections = [];
        foreach ($this->db->query('SELECT id, class_id, name, is_active FROM sections ORDER BY name') as $section) {
            $sections[$section['class_id']][] = $section;
        }
        foreach ($classes as &$class) $class['sections'] = $sections[$class['id']] ?? [];
        unset($class);
        Http::json(['academic_years' => $years, 'active_academic_year' => $this->activeYear(),
            'classes' => $classes, 'subjects' => [], 'users' => [], 'offerings' => []]);
    }

    private function studentFamily(int $id): void
    {
        Http::json($this->studentFamilyProfile($id));
    }

    private function studentFamilyProfile(int $id): array
    {
        $fields = implode(', ', array_map(static fn ($field) => 'f.' . $field, array_keys(self::FAMILY_FIELDS)));
        $query = $this->db->prepare("SELECT $fields, s.father_status, s.mother_status,
                EXISTS(SELECT 1 FROM student_photos p WHERE p.student_id = s.id) AS has_photo
            FROM students s LEFT JOIN student_family_profiles f ON f.student_id = s.id WHERE s.id = ?");
        $query->execute([$id]);
        $family = $query->fetch();
        if (!$family) throw new HttpError(404, 'Student was not found.');
        $hasPhoto = (bool)$family['has_photo'];
        unset($family['has_photo']);
        return ['family' => $family, 'has_photo' => $hasPhoto];
    }

    private function studentRecordDetails(int $id): void
    {
        $studentQuery = $this->db->prepare('SELECT id, admission_number, full_name, phone, date_of_birth, gender,
            father_status, mother_status, guardian_name, guardian_phone, notes, created_at FROM students WHERE id = ?');
        $studentQuery->execute([$id]);
        $student = $studentQuery->fetch();
        if (!$student) throw new HttpError(404, 'Student was not found.');
        $enrollments = $this->db->prepare('SELECT e.id AS enrollment_id, y.id AS academic_year_id, y.name AS academic_year, y.status AS year_status,
            c.name AS class_name, s.name AS section_name, e.status, e.starts_on, e.ends_on
            FROM student_enrollments e JOIN academic_years y ON y.id = e.academic_year_id
            JOIN sections s ON s.id = e.section_id JOIN classes c ON c.id = s.class_id
            WHERE e.student_id = ? ORDER BY (y.status = "active") DESC, y.id DESC');
        $enrollments->execute([$id]);
        $changes = $this->db->prepare('SELECT y.name AS academic_year, h.changed_at, h.old_status, h.new_status,
            CONCAT(oc.name, " · ", os.name) AS old_placement, CONCAT(nc.name, " · ", ns.name) AS new_placement
            FROM student_enrollment_history h JOIN academic_years y ON y.id = h.academic_year_id
            JOIN sections os ON os.id = h.old_section_id JOIN classes oc ON oc.id = os.class_id
            JOIN sections ns ON ns.id = h.new_section_id JOIN classes nc ON nc.id = ns.class_id
            WHERE h.student_id = ? ORDER BY h.changed_at DESC, h.id DESC');
        $changes->execute([$id]);
        $numbers = $this->db->prepare('SELECT admission_number FROM student_admission_number_history
            WHERE student_id = ? AND admission_number <> ? ORDER BY admission_number');
        $numbers->execute([$id, $student['admission_number']]);
        $approved = $this->approvedAnalyticsRows(null, null, null, $id);
        Http::json($this->studentFamilyProfile($id) + [
            'student' => $student,
            'enrollments' => $enrollments->fetchAll(),
            'enrollment_changes' => $changes->fetchAll(),
            'previous_admission_numbers' => $numbers->fetchAll(PDO::FETCH_COLUMN),
            'results' => [...$approved['numeric'], ...$approved['grades']],
            'grading_scale' => $this->gradingScale(),
        ]);
    }

    private function studentPhoto(int $id): void
    {
        $query = $this->db->prepare('SELECT photo_data FROM student_photos WHERE student_id = ?');
        $query->execute([$id]);
        $bytes = $query->fetchColumn();
        if ($bytes === false) throw new HttpError(404, 'Student profile picture was not found.');
        ProfilePhoto::send(ProfilePhoto::MIME, $bytes);
    }

    private function studentProfileSubmission(): array
    {
        if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
            return [Http::body(), null, false];
        }
        try {
            $body = is_string($_POST['student'] ?? null) ? json_decode($_POST['student'], true, 64, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $body = null;
        }
        if (!is_array($body)) throw new HttpError(422, 'Submit the student details and a photo up to 30 MB.');
        $photo = ProfilePhoto::uploaded();
        $remove = $this->booleanValue($_POST['remove_photo'] ?? '0', 'Remove picture');
        if ($photo !== null && $remove) throw new HttpError(422, 'Choose either a new picture or removal.');
        return [$body, $photo, $remove];
    }

    private function saveStudentPhoto(int $id, ?string $photo, bool $remove): void
    {
        if ($remove) $this->db->prepare('DELETE FROM student_photos WHERE student_id = ?')->execute([$id]);
        elseif ($photo !== null) {
            $this->db->prepare('INSERT INTO student_photos (student_id, photo_data) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE photo_data = VALUES(photo_data)')->execute([$id, $photo]);
        }
    }

    private function saveStudentFamily(int $id, array $body): void
    {
        if (!array_key_exists('family', $body)) return;
        if (!is_array($body['family'])) throw new HttpError(422, 'Family details must be an object.');
        $values = [];
        foreach (self::FAMILY_FIELDS as $field => $length) {
            if (!array_key_exists($field, $body['family'])) continue;
            $value = $body['family'][$field];
            $values[$field] = str_ends_with($field, '_email')
                ? $this->profileEmail($value)
                : (str_contains($field, '_cnic')
                    ? $this->profileCnic($value)
                    : (str_contains($field, '_phone') ? $this->profilePhone($value) : $this->nullableString($value, $length)));
        }
        if (!$values) return;
        $fields = array_keys($values);
        $columns = implode(', ', $fields);
        $placeholders = implode(', ', array_fill(0, count($fields), '?'));
        $updates = implode(', ', array_map(static fn ($field) => "$field = VALUES($field)", $fields));
        $this->db->prepare("INSERT INTO student_family_profiles (student_id, $columns) VALUES (?, $placeholders)
            ON DUPLICATE KEY UPDATE $updates")->execute([$id, ...array_values($values)]);
    }

    private function validateStudentFamilySubmission(array $body, string $fatherStatus, string $motherStatus): void
    {
        if (!array_key_exists('family', $body)) return;
        if (!is_array($body['family'])) throw new HttpError(422, 'Family details must be an object.');
        $family = $body['family'];
        $required = [];
        if ($fatherStatus === 'alive') $required += ['father_name' => 180, 'father_phone' => 40];
        if ($motherStatus === 'alive') $required += ['mother_name' => 180, 'mother_phone' => 40];
        $required += [
            'emergency_name_1' => 180,
            'emergency_relationship_1' => 80,
            'emergency_phone_1' => 40,
        ];
        if ($fatherStatus !== 'alive' || $motherStatus !== 'alive') {
            $required += ['guardian_name' => 180, 'guardian_phone' => 40, 'guardian_relationship' => 80];
        }
        foreach ($required as $field => $length) {
            if ($this->nullableString($family[$field] ?? null, $length) === null) {
                throw new HttpError(422, 'Complete the required parent, guardian, and emergency contact details.');
            }
        }
    }

    private function profileEmail(mixed $value): ?string
    {
        $email = $this->nullableString($value, 254);
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new HttpError(422, 'Enter a valid email address.');
        }
        return $email;
    }

    private function profilePhone(mixed $value): ?string
    {
        $phone = $this->nullableString($value, 40);
        if ($phone !== null && !preg_match('/^03[0-9]{9}$/D', $phone)) {
            throw new HttpError(422, 'Enter an 11-digit Pakistan mobile number beginning with 03, without spaces or punctuation.');
        }
        return $phone;
    }

    private function profileCnic(mixed $value): ?string
    {
        $cnic = $this->nullableString($value, 15);
        if ($cnic === null) return null;
        if (!preg_match('/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/D', $cnic)) {
            throw new HttpError(422, 'Enter a 13-digit CNIC, with or without the standard hyphens.');
        }
        return str_replace('-', '', $cnic);
    }

    private function staffProfiles(string $method, array $parts): void
    {
        $actor = Auth::requireRole('hr');
        if ($method === 'GET' && count($parts) === 1) {
            $staff = $this->db->query('SELECT id, username, display_name, role, is_active FROM users ORDER BY display_name, id')->fetchAll();
            Http::json(['staff' => $staff, 'roles' => Auth::ROLE_LABELS]);
        }
        $id = $this->positiveId($parts[1] ?? null, 'Staff member');
        if ($method === 'GET' && count($parts) === 2) {
            $query = $this->db->prepare('SELECT u.display_name, u.email, u.employee_number, p.father_or_husband_name, p.cnic,
                p.phone, p.qualifications, p.professional_history, p.photo_mime IS NOT NULL AS has_photo
                FROM users u LEFT JOIN staff_profiles p ON p.user_id = u.id WHERE u.id = ?');
            $query->execute([$id]);
            $profile = $query->fetch();
            if (!$profile) throw new HttpError(404, 'Staff member was not found.');
            Http::json(['profile' => $profile]);
        }
        if ($method === 'GET' && ($parts[2] ?? '') === 'photo' && count($parts) === 3) {
            $query = $this->db->prepare('SELECT photo_mime, photo_data FROM staff_profiles WHERE user_id = ?');
            $query->execute([$id]);
            $photo = $query->fetch();
            if (!$photo || $photo['photo_data'] === null) throw new HttpError(404, 'Profile picture was not found.');
            ProfilePhoto::send($photo['photo_mime'], $photo['photo_data']);
        }
        if ($method === 'POST' && count($parts) === 2) $this->saveStaffProfile($actor, $id);
        throw new HttpError(405, 'Staff profile endpoint or method was not found.');
    }

    private function saveStaffProfile(array $actor, int $id): void
    {
        foreach (['father_or_husband_name', 'cnic', 'phone', 'email', 'qualifications', 'professional_history'] as $field) {
            if (!array_key_exists($field, $_POST)) throw new HttpError(422, 'Submit all staff profile fields. Fields may be blank.');
        }
        $identity = $this->nullableString($_POST['cnic'], 15);
        if ($identity !== null && !preg_match('/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/D', $identity)) {
            throw new HttpError(422, 'Enter a 13-digit CNIC, with or without the standard hyphens.');
        }
        $cnic = $identity === null ? null : str_replace('-', '', $identity);
        $email = $this->profileEmail($_POST['email']);
        $values = [$this->nullableString($_POST['father_or_husband_name'], 180), $cnic,
            $this->nullableString($_POST['phone'], 40), $this->nullableString($_POST['qualifications'], 5000),
            $this->nullableString($_POST['professional_history'], 10000), $id];
        $bytes = ProfilePhoto::uploaded();
        $remove = $this->booleanValue($_POST['remove_photo'] ?? '0', 'Remove picture');
        if ($bytes !== null && $remove) throw new HttpError(422, 'Choose either a new picture or removal.');

        $this->db->beginTransaction();
        try {
            $user = $this->db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $user->execute([$id]);
            if (!$user->fetchColumn()) throw new HttpError(404, 'Staff member was not found.');
            $this->db->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $id]);
            $this->db->prepare('INSERT INTO staff_profiles (user_id) VALUES (?)
                ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)')->execute([$id]);
            $this->db->prepare('UPDATE staff_profiles SET father_or_husband_name = ?, cnic = ?, phone = ?,
                qualifications = ?, professional_history = ? WHERE user_id = ?')->execute($values);
            if ($bytes !== null || $remove) {
                $this->db->prepare('UPDATE staff_profiles SET photo_mime = ?, photo_data = ? WHERE user_id = ?')
                    ->execute([$bytes === null ? null : ProfilePhoto::MIME, $bytes, $id]);
            }
            $this->writeAudit($actor, 'staff_profile_updated', 'user', (string)$id);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && (string)$error->getCode() === '23000') {
                throw new HttpError(409, 'That CNIC is already attached to another staff profile.');
            }
            throw $error;
        }
        Http::json(['success' => true]);
    }
}
