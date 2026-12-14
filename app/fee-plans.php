<?php
declare(strict_types=1);

trait FeePlans
{
    private function feePlanCatalog(int $year, string $period): array
    {
        $plans = [];
        foreach ($this->db->query('SELECT id,code,name,revision FROM fee_plans ORDER BY id') as $plan) {
            $plans[(int)$plan['id']] = $plan + ['fees'=>null,
                'monthly_revision'=>'','default_revision'=>'','rate_revision'=>'','rate_kind'=>null,'effective_from'=>null];
        }
        $rates = $this->db->prepare('SELECT * FROM fee_plan_rates WHERE academic_year_id=?
            AND ((rate_kind="default" AND period<=?) OR (rate_kind="month" AND period=?))
            ORDER BY (rate_kind="month"),period');
        $rates->execute([$year,$period,$period]);
        foreach ($rates->fetchAll() as $rate) {
            $id = (int)$rate['plan_id'];
            if (!isset($plans[$id])) continue;
            $plans[$id][$rate['rate_kind']==='month' ? 'monthly_revision' : 'default_revision'] = $rate['revision'];
            $plans[$id]['fees'] = json_decode($rate['fees'],true,32,JSON_THROW_ON_ERROR);
            $plans[$id]['rate_revision'] = $rate['revision'];
            $plans[$id]['rate_kind'] = $rate['rate_kind'];
            $plans[$id]['effective_from'] = $rate['period'];
        }
        return $plans;
    }

    private function effectiveStudentFeePlans(int $year, string $period): array
    {
        $query = $this->db->prepare('SELECT * FROM student_fee_plan_assignments WHERE academic_year_id=? AND effective_from<=? ORDER BY effective_from');
        $query->execute([$year,$period]);
        $rows = [];
        foreach ($query->fetchAll() as $row) $rows[(int)$row['student_id']] = $row;
        return $rows;
    }

    private function lockFeePlanYear(int $year, string $period): void
    {
        $query = $this->db->prepare('SELECT status,starts_on,ends_on FROM academic_years WHERE id=? FOR UPDATE');
        $query->execute([$year]);
        $academicYear = $query->fetch();
        if (!$academicYear) throw new HttpError(404,'Academic year was not found.');
        if (!in_array($academicYear['status'],['active','planned'],true)) throw new HttpError(409,'Archived academic years are read-only.');
        $lastDay=(new DateTimeImmutable($period))->format('Y-m-t');
        if (($academicYear['starts_on']!==null && $academicYear['starts_on']>$lastDay)
            || ($academicYear['ends_on']!==null && $academicYear['ends_on']<$period)) {
            throw new HttpError(422,'Choose a billing month within the selected academic year.');
        }
    }

    private function feePlanRevision(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^(?:[a-f0-9]{32})?$/D',$value)) throw new HttpError(422,'Reload the fee structures before saving.');
        return $value;
    }

    private function feePlans(string $method, array $parts): void
    {
        $actor = Auth::requireRole('accounts');
        if ($parts === ['fee-plans','arrangements']) $this->feeArrangementAction($actor,$method);
        if ($parts === ['fee-plans','assignments'] && $method === 'POST') $this->assignStudentFeePlans($actor,Http::body());
        if (count($parts)!==1 || !in_array($method,['GET','POST','PUT','DELETE'],true)) throw new HttpError(405,'Fee structure operation is unavailable.');
        $body = $method==='GET' ? $_GET : Http::body();
        $period = $this->voucherPeriod($body['month'] ?? ($method==='GET' ? date('Y-m') : null));
        $year = $this->positiveId($body['academic_year_id'] ?? ($method==='GET' ? ($this->activeYear()['id'] ?? null) : null),'Academic year');
        if ($method==='GET') {
            $years = $this->db->query('SELECT id,name,status FROM academic_years ORDER BY id DESC')->fetchAll();
            if (!in_array($year,array_map('intval',array_column($years,'id')),true)) throw new HttpError(404,'Academic year was not found.');
            $plans = $this->feePlanCatalog($year,$period);
            $assignments = $this->effectiveStudentFeePlans($year,$period);
            $students = $this->registerRoster($year,null);
            foreach ($students as &$student) {
                $assignment = $assignments[(int)$student['id']] ?? null;
                $plan = $assignment ? ($plans[(int)$assignment['plan_id']] ?? null) : null;
                $student += ['plan_id'=>$plan['id'] ?? null,'plan_code'=>$plan['code'] ?? null,'plan_name'=>$plan['name'] ?? null,
                    'assignment_revision'=>$assignment['revision'] ?? '', 'effective_from'=>$assignment['effective_from'] ?? null,
                    'has_rates'=>($plan['fees'] ?? null)!==null];
            }
            unset($student);
            Http::json(['plans'=>array_values($plans),'students'=>$students,'academic_years'=>$years,
                'academic_year_id'=>$year,'month'=>substr($period,0,7),'components'=>self::STRUCTURE_FEES]);
        }
        $id = isset($body['plan_id']) && $body['plan_id']!=='' ? $this->positiveId($body['plan_id'],'Fee structure') : null;
        if ($method==='DELETE' && $id===null) throw new HttpError(422,'Choose a fee structure.');
        $revision = $this->feePlanRevision($body['expected_revision'] ?? null);
        $monthlyRevision = $this->feePlanRevision($body['expected_monthly_revision'] ?? null);
        $defaultRevision = $this->feePlanRevision($body['expected_default_revision'] ?? null);
        $mode = $method==='DELETE' ? 'month' : ($body['save_mode'] ?? null);
        if (!in_array($mode,['month','default'],true)) throw new HttpError(422,'Choose default or this month only.');
        $name = $method==='DELETE' ? null : $this->nullableString($body['name'] ?? null,180);
        if ($method!=='DELETE' && !$name) throw new HttpError(422,'Enter a name for the fee structure.');
        $code = $method==='DELETE' ? null : $this->nullableString($body['code'] ?? null,40);
        if ($method!=='DELETE' && ($code===null || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,39}$/D',$code))) {
            throw new HttpError(422,'Enter a Structure ID starting with a letter or number. Use letters, numbers, hyphens, underscores, or periods.');
        }
        $fees = [];
        if ($method!=='DELETE') {
            foreach (self::STRUCTURE_FEES as $key=>$label) {
                $value = is_array($body['fees'] ?? null) ? ($body['fees'][$key] ?? null) : null;
                if (!is_string($value) || !preg_match($key==='adjustment' ? '/^-?[0-9]{1,7}(?:\.[0-9]{1,2})?$/D' : '/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D',$value)) throw new HttpError(422,'Enter a valid PKR amount for '.$label.'.');
                $fees[$key.'_minor'] = (float)$value==0.0 ? 0 : $this->monthlyMinor($value,$key==='adjustment');
            }
            if (array_sum($fees)<0 || array_sum($fees)>999999999) throw new HttpError(422,'The total must be between PKR 0 and PKR 9,999,999.99.');
        }
        $this->db->beginTransaction();
        try {
            $this->lockFeePlanYear($year,$period);
            $before = null;
            if ($id!==null) {
                $find = $this->db->prepare('SELECT * FROM fee_plans WHERE id=? FOR UPDATE');$find->execute([$id]);$before=$find->fetch();
                if (!$before) throw new HttpError(404,'Fee structure was not found.');
            }
            if (($before['revision'] ?? '')!==$revision) throw new HttpError(409,'This fee structure changed. Reload before saving.');
            $effective = $id!==null ? ($this->feePlanCatalog($year,$period)[$id] ?? null) : null;
            if (($effective['monthly_revision'] ?? '')!==$monthlyRevision || ($effective['default_revision'] ?? '')!==$defaultRevision) throw new HttpError(409,'The fee amounts changed. Reload before saving.');
            if ($id===null) {
                $this->db->prepare('INSERT INTO fee_plans(code,name,revision,created_by)VALUES(?,?,?,?)')->execute([$code,$name,bin2hex(random_bytes(16)),$actor['id']]);$id=(int)$this->db->lastInsertId();
            } elseif ($method!=='DELETE') {
                $this->db->prepare('UPDATE fee_plans SET code=?,name=?,revision=? WHERE id=?')->execute([$code,$name,bin2hex(random_bytes(16)),$id]);
            }
            if ($method==='DELETE') {
                $this->db->prepare('DELETE FROM fee_plan_rates WHERE plan_id=? AND academic_year_id=? AND period=? AND rate_kind="month"')->execute([$id,$year,$period]);
            } else {
                $this->db->prepare('INSERT INTO fee_plan_rates(plan_id,academic_year_id,period,rate_kind,fees,revision,updated_by)VALUES(?,?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE fees=VALUES(fees),revision=VALUES(revision),updated_by=VALUES(updated_by)')
                    ->execute([$id,$year,$period,$mode,json_encode($fees,JSON_THROW_ON_ERROR),bin2hex(random_bytes(16)),$actor['id']]);
                if ($mode==='default') $this->db->prepare('DELETE FROM fee_plan_rates WHERE plan_id=? AND academic_year_id=? AND period=? AND rate_kind="month"')->execute([$id,$year,$period]);
            }
            $this->writeAudit($actor,$method==='DELETE'?'fee_plan_exception_removed':'fee_plan_saved','fee_plan',(string)$id,
                ['code'=>$code ?? $before['code'],'name'=>$name,'year'=>$year,'month'=>$period,'save_mode'=>$mode,'before'=>$before,'before_rates'=>$effective,'fees_minor'=>$fees]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof PDOException && $error->getCode()==='23000' && str_contains($error->getMessage(),'uq_fee_plan_code')) {
                throw new HttpError(409,'That Structure ID is already in use.');
            }
            throw $error;
        }
        Http::json(['success'=>true,'plan_id'=>$id,'code'=>$code ?? $before['code']]);
    }

    private function assignStudentFeePlans(array $actor, array $body): void
    {
        $year = $this->positiveId($body['academic_year_id'] ?? null,'Academic year');
        $period = $this->voucherPeriod($body['month'] ?? null);
        $plan = $this->positiveId($body['plan_id'] ?? null,'Fee structure');
        $students = $body['student_ids'] ?? null;
        $expected = $body['expected_assignments'] ?? null;
        if (!is_array($students) || !$students || count($students)>5000 || !is_array($expected)) throw new HttpError(422,'Select between 1 and 5,000 students.');
        $students = array_map(fn($id)=>$this->positiveId($id,'Student'),$students);
        if (count(array_unique($students))!==count($students)) throw new HttpError(422,'Select each student only once.');
        sort($students,SORT_NUMERIC);
        foreach ($students as $student) $this->feePlanRevision($expected[$student] ?? null);
        $this->db->beginTransaction();
        try {
            $this->lockFeePlanYear($year,$period);
            $query = $this->db->prepare('SELECT id FROM fee_plans WHERE id=? FOR UPDATE');$query->execute([$plan]);
            if (!$query->fetchColumn()) throw new HttpError(404,'Fee structure was not found.');
            $check = $this->db->prepare('SELECT id FROM student_enrollments WHERE student_id=? AND academic_year_id=? AND status="active" FOR UPDATE');
            $current = $this->effectiveStudentFeePlans($year,$period);
            $before = [];
            foreach ($students as $student) {
                $check->execute([$student,$year]);
                if (!$check->fetchColumn()) throw new HttpError(422,'Every selected student must be enrolled in the selected academic year.');
                $assignment = $current[$student] ?? null;
                if (($assignment['revision'] ?? '')!==$expected[$student]) throw new HttpError(409,'A student assignment changed. Reload before assigning.');
                $before[$student] = $assignment;
            }
            $save = $this->db->prepare('INSERT INTO student_fee_plan_assignments(student_id,academic_year_id,effective_from,plan_id,revision,assigned_by)VALUES(?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),revision=VALUES(revision),assigned_by=VALUES(assigned_by),assigned_at=CURRENT_TIMESTAMP');
            foreach ($students as $student) $save->execute([$student,$year,$period,$plan,bin2hex(random_bytes(16)),$actor['id']]);
            $this->writeAudit($actor,'student_fee_plans_assigned','fee_plan',(string)$plan,['academic_year_id'=>$year,'effective_from'=>$period,'student_ids'=>$students,'before'=>$before]);
            $this->db->commit();
        } catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack();throw $error; }
        Http::json(['success'=>true,'assigned'=>count($students)]);
    }
}
