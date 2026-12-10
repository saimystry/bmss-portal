<?php
declare(strict_types=1);

trait FeeStructure
{
    private const STRUCTURE_FEES = [
        'registration' => 'Registration fee', 'security' => 'Security fee',
        'annual' => 'Annual resource charges', 'tuition' => 'Tuition fee',
        'admission' => 'Admission fee', 'ict' => 'ICT fee', 'lms' => 'LMS charges',
        'arrears' => 'Arrears', 'adjustment' => 'Adjustment', 'fine' => 'Fine',
    ];

    private function feeStructure(string $method, array $parts): void
    {
        $actor = Auth::requireRole('accounts');
        if (count($parts) !== 1) throw new HttpError(404, 'Fee structure endpoint was not found.');
        if (!in_array($method, ['GET', 'PUT', 'DELETE'], true)) throw new HttpError(405, 'Fee structure method is not supported.');
        $body = $method === 'GET' ? $_GET : Http::body();
        $period = $this->voucherPeriod($body['month'] ?? ($method === 'GET' ? date('Y-m') : null));
        $defaultYear = $method === 'GET' && !isset($body['academic_year_id'])
            ? $this->db->query('SELECT id FROM academic_years ORDER BY (status="active") DESC,id DESC LIMIT 1')->fetchColumn() : null;
        $year = $this->positiveId($body['academic_year_id'] ?? $defaultYear, 'Academic year');
        if ($method === 'GET') {
            $years = $this->db->query('SELECT id,name,status FROM academic_years ORDER BY id DESC')->fetchAll();
            if (!in_array($year, array_map('intval', array_column($years, 'id')), true)) throw new HttpError(404, 'Academic year was not found.');
            $classes = $this->db->query('SELECT id,name,is_active FROM classes ORDER BY sort_order,name')->fetchAll();
            $sections = $this->db->query('SELECT id,class_id,name,is_active FROM sections ORDER BY name,id')->fetchAll();
            $classRates = $this->db->prepare('SELECT * FROM class_fee_structures WHERE academic_year_id=? AND period=?');
            $classRates->execute([$year,$period]);
            $sectionRates = $this->db->prepare('SELECT * FROM section_fee_structures WHERE academic_year_id=? AND period=?');
            $sectionRates->execute([$year,$period]);
            Http::json(['academic_years'=>$years,'classes'=>$classes,'sections'=>$sections,
                'class_rates'=>$classRates->fetchAll(),'section_rates'=>$sectionRates->fetchAll(),
                'class_defaults'=>$this->effectiveFeeDefaults('class_fee_defaults','class_id',$year,$period),
                'section_defaults'=>$this->effectiveFeeDefaults('section_fee_defaults','section_id',$year,$period),
                'academic_year_id'=>$year,'month'=>substr($period,0,7),'components'=>self::STRUCTURE_FEES]);
        }

        $class = $this->positiveId($body['class_id'] ?? null, 'Class');
        $sectionValue = $body['section_id'] ?? null;
        $section = $sectionValue === null || $sectionValue === '' ? null : $this->positiveId($sectionValue, 'Section');
        $saveMode = $method === 'DELETE' ? 'month' : ($body['save_mode'] ?? null);
        if (!in_array($saveMode, ['default','month'], true)) throw new HttpError(422, 'Choose whether to update the default or only this month.');
        $revision = $body['expected_revision'] ?? null;
        if (!is_string($revision) || !preg_match('/^(?:[a-f0-9]{32})?$/D', $revision)) throw new HttpError(422, 'Reload the fee structure before saving.');
        $defaultRevision = $body['expected_default_revision'] ?? null;
        if (!is_string($defaultRevision) || !preg_match('/^(?:[a-f0-9]{32})?$/D', $defaultRevision)) throw new HttpError(422, 'Reload the fee structure before saving.');
        $fees = [];
        if ($method === 'PUT') {
            foreach (self::STRUCTURE_FEES as $key => $label) {
                if (!isset($body['fees']) || !is_array($body['fees']) || !array_key_exists($key, $body['fees'])) throw new HttpError(422, 'Enter an amount for '.$label.'. Use 0 when it does not apply.');
                $value = $body['fees'][$key];
                if (!is_string($value) || !preg_match($key === 'adjustment' ? '/^-?[0-9]{1,7}(?:\.[0-9]{1,2})?$/D' : '/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D', $value)) throw new HttpError(422, $label.' must be a valid PKR amount with up to two decimal places.');
                $fees[$key.'_minor'] = (float)$value == 0.0 ? 0 : $this->monthlyMinor($value, $key === 'adjustment');
            }
            if (array_sum($fees) < 0 || array_sum($fees) > 999999999) throw new HttpError(422, 'The total must be between PKR 0 and PKR 9,999,999.99.');
        }
        $this->db->beginTransaction();
        try {
            // The year lock also serializes creation of a previously absent rate row.
            $findYear = $this->db->prepare('SELECT status FROM academic_years WHERE id=? FOR UPDATE');
            $findYear->execute([$year]);
            $status = $findYear->fetchColumn();
            if ($status === false) throw new HttpError(404, 'Academic year was not found.');
            if (!in_array($status, ['active','planned'], true)) throw new HttpError(409, 'Archived academic years are read-only.');
            $findClass = $this->db->prepare('SELECT id FROM classes WHERE id=? AND is_active=1');
            $findClass->execute([$class]);
            if (!$findClass->fetchColumn()) throw new HttpError(422, 'Choose an active class.');
            if ($section !== null) {
                $findSection = $this->db->prepare('SELECT id FROM sections WHERE id=? AND class_id=? AND is_active=1');
                $findSection->execute([$section,$class]);
                if (!$findSection->fetchColumn()) throw new HttpError(422, 'Choose an active section in this class.');
            }
            $table = $section === null ? 'class_fee_structures' : 'section_fee_structures';
            $column = $section === null ? 'class_id' : 'section_id';
            $scope = $section ?? $class;
            $defaultTable = $section === null ? 'class_fee_defaults' : 'section_fee_defaults';
            $findDefault = $this->db->prepare("SELECT * FROM $defaultTable WHERE academic_year_id=? AND $column=? AND period<=? ORDER BY period DESC LIMIT 1 FOR UPDATE");
            $findDefault->execute([$year,$scope,$period]);
            $beforeDefault = $findDefault->fetch();
            if (($beforeDefault['revision'] ?? '') !== $defaultRevision) throw new HttpError(409, 'The default changed in another session. Reload it before saving.');
            $existing = $this->db->prepare("SELECT * FROM $table WHERE academic_year_id=? AND period=? AND $column=? FOR UPDATE");
            $existing->execute([$year,$period,$scope]);
            $before = $existing->fetch();
            if (($before['revision'] ?? '') !== $revision) throw new HttpError(409, 'This structure changed in another session. Reload it before saving.');
            $monthlyTable = $table;
            if ($method === 'DELETE') {
                $this->db->prepare("DELETE FROM $table WHERE academic_year_id=? AND period=? AND $column=?")->execute([$year,$period,$scope]);
            } else {
                if ($saveMode === 'default') $table = $defaultTable;
                $values = [...$fees,'revision'=>bin2hex(random_bytes(16))];
                $columns = implode(',', array_keys($values));
                $placeholders = implode(',', array_fill(0,count($values),'?'));
                $updates = implode(',',array_map(static fn($name)=>"$name=VALUES($name)",array_keys($values)));
                $this->db->prepare("INSERT INTO $table(academic_year_id,period,$column,$columns) VALUES(?,?,?,$placeholders) ON DUPLICATE KEY UPDATE $updates")
                    ->execute([$year,$period,$scope,...array_values($values)]);
                if ($saveMode === 'default') {
                    // This choice replaces the selected month's exception, but
                    // leaves other saved months and later default versions alone.
                    $this->db->prepare("DELETE FROM $monthlyTable WHERE academic_year_id=? AND period=? AND $column=?")->execute([$year,$period,$scope]);
                }
            }
            $this->writeAudit($actor, $method === 'DELETE' ? 'fee_structure_inherited' : 'fee_structure_saved', 'fee_structure', "$year:$period:$class:".($section ?? 'class'),
                ['academic_year_id'=>$year,'month'=>substr($period,0,7),'save_mode'=>$saveMode,'class_id'=>$class,'section_id'=>$section,'before'=>$before ?: null,'before_default'=>$beforeDefault ?: null,'fees_minor'=>$method === 'DELETE' ? null : $fees]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        Http::json(['success'=>true]);
    }

    private function effectiveFeeDefaults(string $table, string $scope, int $year, string $period): array
    {
        $query = $this->db->prepare("SELECT r.* FROM $table r WHERE r.academic_year_id=? AND r.period<=?
            AND NOT EXISTS (SELECT 1 FROM $table newer WHERE newer.academic_year_id=r.academic_year_id
                AND newer.$scope=r.$scope AND newer.period>r.period AND newer.period<=?)");
        $query->execute([$year,$period,$period]);
        return $query->fetchAll();
    }
}
