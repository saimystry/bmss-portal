<?php
declare(strict_types=1);

trait AdmissionsDashboard
{
    // Only pick enrollments shown in Student Records, preferring the active year.
    private const LATEST_ADMISSIONS_ENROLLMENT = 'student_enrollments e ON e.id = (
        SELECT candidate.id FROM student_enrollments candidate
        JOIN academic_years y ON y.id = candidate.academic_year_id AND y.status <> "planned"
        WHERE candidate.student_id = st.id
        ORDER BY (y.status = "active") DESC, y.id DESC, candidate.id DESC LIMIT 1
    )';

    private function admissionsDashboard(): void
    {
        $year = $this->activeYear();
        $month = new DateTimeImmutable('first day of this month midnight');
        $nextMonth = $month->modify('+1 month');
        $bounds = [$month->format('Y-m-d H:i:s'), $nextMonth->format('Y-m-d H:i:s')];
        $snapshot = ['new_students' => 0, 'enrolled' => 0, 'departures' => 0, 'classes' => []];
        if ($year) {
            $classes = $this->db->prepare('SELECT c.id AS class_id, c.name AS class_name,
                SUM(e.status = "active") AS enrolled,
                SUM(st.created_at >= ? AND st.created_at < ?) AS new_students
                FROM student_enrollments e JOIN students st ON st.id = e.student_id
                JOIN sections sec ON sec.id = e.section_id JOIN classes c ON c.id = sec.class_id
                WHERE e.academic_year_id = ?
                GROUP BY c.id, c.name, c.sort_order ORDER BY c.sort_order, c.name');
            $classes->execute([...$bounds, $year['id']]);
            $snapshot['classes'] = $classes->fetchAll();
            foreach (['enrolled', 'new_students'] as $metric) {
                $snapshot[$metric] = array_sum(array_column($snapshot['classes'], $metric));
            }
            $departures = $this->db->prepare('SELECT COUNT(DISTINCT student_id) FROM student_enrollment_history
                WHERE academic_year_id = ? AND changed_at >= ? AND changed_at < ?
                AND new_status IN ("transferred", "sor", "withdrawn")
                AND old_status NOT IN ("transferred", "sor", "withdrawn")');
            $departures->execute([$year['id'], ...$bounds]);
            $snapshot['departures'] = (int)$departures->fetchColumn();
        }
        Http::json([
            'academic_year' => $year['name'] ?? null,
            'month' => $month->format('F Y'),
            'snapshot' => $snapshot,
            'recent' => $this->admissionsRecent(),
        ]);
    }

    private function admissionsRecent(): array
    {
        $join = self::LATEST_ADMISSIONS_ENROLLMENT;
        $query = $this->db->query("SELECT a.action, a.details, a.created_at, u.display_name AS actor_name,
                st.id AS student_id, st.full_name, st.admission_number, e.academic_year_id
            FROM audit_events a LEFT JOIN users u ON u.id = a.actor_id
            LEFT JOIN admission_fee_challans f ON a.entity_type = 'admission_fee_challan' AND f.id = CAST(a.entity_id AS UNSIGNED)
            LEFT JOIN student_enrollments fee_enrollment ON fee_enrollment.id = f.enrollment_id
            LEFT JOIN students st ON st.id = CASE WHEN a.entity_type = 'student' THEN CAST(a.entity_id AS UNSIGNED)
                ELSE fee_enrollment.student_id END
            LEFT JOIN $join
            WHERE (a.entity_type = 'student' AND a.action IN ('student_created', 'student_updated') AND st.id IS NOT NULL)
                OR (a.entity_type = 'academic_year' AND a.action = 'students_moved')
                OR (f.id IS NOT NULL AND a.action IN ('admission_fee_requested','admission_fee_issue','admission_fee_payment','admission_fee_revise'))
            ORDER BY a.created_at DESC, a.id DESC LIMIT 12");
        $events = [];
        foreach ($query as $row) {
            $details = json_decode($row['details'] ?? '', true);
            if (!is_array($details)) $details = [];
            $moved = is_array($details['student_ids'] ?? null) ? count($details['student_ids']) : null;
            $label = match ($row['action']) {
                'student_created' => 'Student added',
                'students_moved' => $moved === 1 ? '1 student moved' : ($moved ? "$moved students moved" : 'Students moved'),
                'admission_fee_requested' => 'Admission challan requested',
                'admission_fee_issue' => 'Admission challan issued',
                'admission_fee_payment' => 'Admission payment verified',
                'admission_fee_revise' => 'Admission challan revision requested',
                default => $this->admissionsUpdateLabel($details),
            };
            $events[] = [
                'label' => $label, 'student_id' => $row['student_id'], 'full_name' => $row['full_name'],
                'admission_number' => $row['admission_number'], 'academic_year_id' => $row['academic_year_id'],
                'actor_name' => $details['actor_display_name'] ?? $row['actor_name'],
                'happened_at' => (new DateTimeImmutable($row['created_at']))->format(DateTimeInterface::ATOM),
            ];
        }
        return $events;
    }

    private function admissionsUpdateLabel(array $details): string
    {
        $before = $details['before'] ?? [];
        $after = $details['after'] ?? [];
        if (isset($before['status'], $after['status']) && $before['status'] !== $after['status']) {
            return match ($after['status']) {
                'active' => 'Enrollment reactivated',
                'sor', 'withdrawn' => 'Struck off register',
                'transferred' => 'Student transferred',
                'graduated' => 'Student graduated',
                'inactive' => 'Enrollment deactivated',
                default => 'Enrollment status changed',
            };
        }
        if (isset($before['section_id'], $after['section_id']) && (int)$before['section_id'] !== (int)$after['section_id']) {
            return 'Class or section changed';
        }
        return 'Student record updated';
    }

    private function admissionsSearch(array $body): void
    {
        $term = $this->nullableString($body['query'] ?? null, 100);
        if ($term === null || mb_strlen($term) < 2) throw new HttpError(422, 'Enter at least two characters.');
        $pattern = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $digits = preg_match('/^[0-9+()\s-]+$/D', $term) ? preg_replace('/\D/', '', $term) : '';
        $phoneMatch = strlen($digits) >= 3 ? ' OR CONCAT_WS(" ",
            REGEXP_REPLACE(st.phone, "[^0-9]", ""), REGEXP_REPLACE(st.guardian_phone, "[^0-9]", ""),
            REGEXP_REPLACE(f.father_phone, "[^0-9]", ""), REGEXP_REPLACE(f.mother_phone, "[^0-9]", "")) LIKE ?' : '';
        $params = array_fill(0, 6, $pattern);
        if ($phoneMatch !== '') $params[] = '%' . $digits . '%';
        $join = self::LATEST_ADMISSIONS_ENROLLMENT;
        $query = $this->db->prepare("SELECT st.id AS student_id, st.full_name, st.admission_number, e.academic_year_id,
                e.status, c.name AS class_name, sec.name AS section_name, y.name AS academic_year
            FROM students st JOIN $join
            JOIN sections sec ON sec.id = e.section_id JOIN classes c ON c.id = sec.class_id
            JOIN academic_years y ON y.id = e.academic_year_id
            LEFT JOIN student_family_profiles f ON f.student_id = st.id
            WHERE st.full_name LIKE ? ESCAPE '!' OR st.admission_number LIKE ? ESCAPE '!'
                OR st.guardian_name LIKE ? ESCAPE '!' OR f.father_name LIKE ? ESCAPE '!' OR f.mother_name LIKE ? ESCAPE '!'
                OR EXISTS (SELECT 1 FROM student_admission_number_history h
                    WHERE h.student_id = st.id AND h.admission_number LIKE ? ESCAPE '!')
                $phoneMatch
            ORDER BY (y.status = 'active') DESC, st.full_name, st.id LIMIT 21");
        $query->execute($params);
        $matches = $query->fetchAll();
        $phone = strlen($digits) >= 3 ? ' OR REGEXP_REPLACE(ap.contact_phone, "[^0-9]", "") LIKE ?' : '';
        $applications = $this->db->prepare("SELECT ap.id, ap.full_name, ap.status, y.name AS academic_year, c.name AS class_name, s.name AS section_name
            FROM admission_applications ap JOIN academic_years y ON y.id=ap.academic_year_id
            LEFT JOIN sections s ON s.id=ap.section_id LEFT JOIN classes c ON c.id=s.class_id
            WHERE ap.student_id IS NULL AND (ap.full_name LIKE ? ESCAPE '!' OR ap.contact_name LIKE ? ESCAPE '!'
                OR CONCAT('APP-', LPAD(ap.id,GREATEST(6,LENGTH(ap.id)),'0')) LIKE ? ESCAPE '!' $phone)
            ORDER BY ap.updated_at DESC,ap.id DESC LIMIT 21");
        $applicationParams = [$pattern,$pattern,$pattern];
        if ($phone !== '') $applicationParams[] = '%' . $digits . '%';
        $applications->execute($applicationParams);
        $appMatches = $applications->fetchAll();
        foreach ($appMatches as &$app) $app['application_number'] = $this->applicationNumber((int)$app['id']);
        unset($app);
        Http::json(['students' => array_slice($matches, 0, 20), 'applications' => array_slice($appMatches, 0, 20),
            'has_more' => count($matches) > 20 || count($appMatches) > 20]);
    }
}
