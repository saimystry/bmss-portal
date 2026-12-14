<?php
declare(strict_types=1);

trait StudentFeeRegister
{
    private function registerBills(int $student, string $period, ?string $asOf = null): array
    {
        $query = $this->db->prepare('SELECT * FROM student_fee_bills WHERE student_id=? AND period<=? ORDER BY period,id');
        $query->execute([$student,$period]);
        $asOf ??= date('Y-m-d');
        $bills=array_map(static function(array $bill) use ($asOf): array {
            $bill['items'] = json_decode($bill['items'],true,32,JSON_THROW_ON_ERROR);
            $late = $bill['due_on'] < $asOf && (int)$bill['paid_minor'] < (int)$bill['total_minor'];
            $bill['effective_fine_minor'] = max((int)$bill['fine_minor'], (int)$bill['retained_fine_minor'], $late ? (int)($bill['late_fee_policy_minor'] ?? 50000) : 0);
            $bill['balance_minor'] = (int)$bill['total_minor'] + $bill['effective_fine_minor'] - (int)$bill['paid_minor'];
            return $bill;
        }, $query->fetchAll());
        return $this->registerChargeLines($student,$bills);
    }

    private function registerChargeLines(int $student,array $bills): array
    {
        $paid=[];$legacy=[];
        if (array_sum(array_column($bills,'paid_minor'))>0) {
            $receipts=$this->db->prepare('SELECT allocations FROM student_fee_receipts WHERE student_id=? AND reversed_at IS NULL ORDER BY id');
            $receipts->execute([$student]);
            foreach ($receipts->fetchAll(PDO::FETCH_COLUMN) as $json) {
                foreach (json_decode($json,true,32,JSON_THROW_ON_ERROR) as $allocation) {
                    $id=$allocation['bill_id'];$key=$allocation['line_key'] ?? null;
                    if ($key===null || $key==='legacy-balance') $legacy[$id]=true;
                    else $paid[$id][$key]=($paid[$id][$key] ?? 0)+(int)$allocation['amount_minor'];
                }
            }
        }
        foreach ($bills as &$bill) {
            $id=(int)$bill['id'];
            if (isset($legacy[$id]) || array_sum($paid[$id] ?? [])!==(int)$bill['paid_minor']) {
                $bill['charge_lines']=[['key'=>'legacy-balance','label'=>'Bill balance · older payment allocation',
                    'amount_minor'=>(int)$bill['total_minor']+$bill['effective_fine_minor'],'paid_minor'=>(int)$bill['paid_minor'],'balance_minor'=>$bill['balance_minor']]];
                continue;
            }
            $lines=[];$credits=0;
            foreach ($bill['items'] as $item) if ((int)$item['amount_minor']<0) $credits-=(int)$item['amount_minor'];
            foreach ($bill['items'] as $item) {
                $amount=(int)$item['amount_minor'];
                if ($amount<0) continue;
                $credit=min($credits,$amount);$credits-=$credit;
                $item['adjustment_credit_minor']=$credit;$item['amount_minor']=$amount-$credit;
                $lines[]=$item;
            }
            if ($bill['effective_fine_minor']>0) $lines[]=['key'=>'late-fee','label'=>'Late fee','amount_minor'=>$bill['effective_fine_minor']];
            foreach ($lines as &$line) {
                $line['paid_minor']=$paid[$id][$line['key']] ?? 0;
                $line['balance_minor']=$line['amount_minor']-$line['paid_minor'];
            }
            unset($line);
            $bill['charge_lines']=$lines;
        }
        unset($bill);
        return $bills;
    }

    private function registerOpenLines(array $bills): array
    {
        $lines=[];
        foreach ($bills as $bill) {
            foreach ($bill['charge_lines'] as $line) {
                if ($line['balance_minor']>0) $lines[]=$line+['bill_id'=>(int)$bill['id'],'period'=>$bill['period']];
            }
        }
        return $lines;
    }

    private function registerBillingRoster(int $year, string $period, ?int $section, ?int $class, bool $includeBalances = false): array
    {
        $lastDay = (new DateTimeImmutable($period))->format('Y-m-t');
        $query = $this->db->prepare('SELECT st.id,st.admission_number,st.full_name,e.id AS enrollment_id,
            CASE WHEN h.id IS NULL THEN e.starts_on ELSE h.old_starts_on END AS enrollment_start,
            sec.id AS section_id,sec.class_id,sec.name AS section_name,c.name AS class_name,
            EXISTS(SELECT 1 FROM student_photos photo WHERE photo.student_id=st.id) AS has_photo
            FROM student_enrollments e JOIN students st ON st.id=e.student_id
            LEFT JOIN student_enrollment_history h ON h.id=(SELECT first_change.id FROM student_enrollment_history first_change
                WHERE first_change.enrollment_id=e.id AND first_change.changed_at>=DATE_ADD(?,INTERVAL 1 DAY)
                ORDER BY first_change.changed_at,first_change.id LIMIT 1)
            JOIN sections sec ON sec.id=COALESCE(h.old_section_id,e.section_id) JOIN classes c ON c.id=sec.class_id
            WHERE e.academic_year_id=? AND ((
                (CASE WHEN h.id IS NULL THEN e.starts_on ELSE h.old_starts_on END IS NULL OR CASE WHEN h.id IS NULL THEN e.starts_on ELSE h.old_starts_on END<=?)
                AND (CASE WHEN h.id IS NULL THEN e.ends_on ELSE h.old_ends_on END IS NULL OR CASE WHEN h.id IS NULL THEN e.ends_on ELSE h.old_ends_on END>=?)
                AND (COALESCE(h.old_status,e.status)="active" OR (h.id IS NULL AND e.status<>"inactive" AND e.ends_on IS NOT NULL))
            ) OR (? AND (
                EXISTS(SELECT 1 FROM student_fee_bills b WHERE b.student_id=e.student_id AND b.period<=?
                    AND (b.academic_year_id=e.academic_year_id OR b.paid_minor<b.total_minor+GREATEST(b.fine_minor,b.retained_fine_minor)))
                OR EXISTS(SELECT 1 FROM student_fee_installment_plans p WHERE p.student_id=e.student_id
                    AND p.academic_year_id=e.academic_year_id AND p.origin_bill_id IS NOT NULL)
            )))
            AND (? IS NULL OR sec.id=?) AND (? IS NULL OR sec.class_id=?) ORDER BY c.sort_order,sec.name,st.full_name,st.id');
        $query->execute([$lastDay,$year,$lastDay,$period,(int)$includeBalances,$period,$section,$section,$class,$class]);
        return $query->fetchAll();
    }

    private function registerRoster(int $year, ?int $section, ?int $class = null): array
    {
        $query = $this->db->prepare('SELECT st.id,st.admission_number,st.full_name,e.id AS enrollment_id,e.section_id,
            sec.class_id,sec.name AS section_name,c.name AS class_name FROM students st
            JOIN student_enrollments e ON e.student_id=st.id AND e.academic_year_id=? AND e.status="active"
            JOIN sections sec ON sec.id=e.section_id JOIN classes c ON c.id=sec.class_id
            WHERE (? IS NULL OR e.section_id=?) AND (? IS NULL OR sec.class_id=?) ORDER BY c.sort_order,sec.name,st.full_name,st.id');
        $query->execute([$year,$section,$section,$class,$class]);
        return $query->fetchAll();
    }

    private function registerProposal(int $year, string $period, ?int $section, ?int $class = null, ?int $onlyStudent = null): array
    {
        $plans=$this->feePlanCatalog($year,$period);
        $assignments=$this->effectiveStudentFeePlans($year,$period);
        $enrolled=array_fill_keys(array_column($this->registerBillingRoster($year,$period,$section,$class),'id'),true);
        $roster=$this->registerBillingRoster($year,$period,$section,$class,true);$rows=[];
        $already=$this->db->prepare('SELECT id FROM student_fee_bills WHERE student_id=? AND period=?');
        $firstAssignment=$this->db->prepare('SELECT MIN(effective_from) FROM student_fee_plan_assignments WHERE student_id=? AND academic_year_id=?');
        $priorPeriods=[];
        $claims=$this->db->prepare('SELECT charge_key,bill_id FROM student_fee_claims WHERE student_id=?');
        $registration=$this->db->prepare('SELECT 1 FROM admission_applications WHERE student_id=? AND registration_method IS NOT NULL AND registration_amount_minor>0 LIMIT 1');
        $admission=$this->db->prepare('SELECT f.line_items,f.tuition_period,f.due_on,COALESCE(e.academic_year_id,a.academic_year_id) AS academic_year_id FROM admission_fee_challans f
            LEFT JOIN student_enrollments e ON e.id=f.enrollment_id
            LEFT JOIN admission_applications a ON a.id=f.application_id
            WHERE (e.student_id=? OR a.student_id=?) AND f.state IN ("issued","paid")');
        foreach($roster as $student){
            $id=(int)$student['id'];
            if ($onlyStudent!==null && $id!==$onlyStudent) continue;
            $already->execute([$id,$period]);$bill=$already->fetchColumn();
            $assignment=$assignments[$id] ?? null;
            $plan=$assignment ? ($plans[(int)$assignment['plan_id']] ?? null) : null;
            $rate=$plan['fees'] ?? null;
            $items=[];$used=[];$excluded=[];
            $claims->execute([$id]);$used=$claims->fetchAll(PDO::FETCH_KEY_PAIR);
            $registration->execute([$id]);
            if ($registration->fetchColumn()) $used['registration']=true;
            $admission->execute([$id,$id]);
            foreach($admission->fetchAll() as $existing){
                foreach(json_decode($existing['line_items'] ?? '[]',true,32,JSON_THROW_ON_ERROR) as $item){
                    if ((int)($item['amount_minor'] ?? 0)<=0) continue;
                    $head=$this->feeCategory((string)($item['label'] ?? ''));
                    if(in_array($head,['registration','admission','security'],true)) $used[$head]=true;
                    if($head==='annual' && (int)$existing['academic_year_id']===$year)$used['annual:'.$year]=true;
                    if($head==='tuition' && $existing['tuition_period']===$period)$used['tuition:'.$period]=true;
                    $chargeMonth=$existing['tuition_period'] ?? (substr((string)$existing['due_on'],0,7).'-01');
                    if(in_array($head,['ict','lms'],true) && $chargeMonth===$period)$used[$head.':'.$period]=true;
                }
            }
            $arrangements=$this->feeArrangements($year,$id);
            if (!isset($enrolled[$id])) {
                // Installed obligations can remain due after regular billing stops.
                $arrangements['schedules']=array_values(array_filter($arrangements['schedules'],static fn($schedule)=>
                    $schedule['origin_bill_id']!==null || isset($used['installment:'.$schedule['id'].':1'])));
                if (!$arrangements['schedules']) continue;
                $rate=null;
            }
            $scheduled=array_column($arrangements['schedules'],null,'charge_key');
            $additionalClaims=[];
            $scheduleIssue=null;
            if($rate){
                foreach(self::STRUCTURE_FEES as $head=>$label){
                    if(in_array($head,['arrears','fine'],true))continue;
                    $amount=(int)$rate[$head.'_minor'];if(!$amount)continue;
                    $key=$this->feeChargeKey($head,$year,$period);
                    if (isset($scheduled[$key])) continue;
                    if(isset($used[$key])){$excluded[]=$label.' already charged';continue;}
                    $discount=$amount>0?$this->feeDiscountFor($arrangements['discounts'],$head,$period,$amount):0;
                    $items[]=['key'=>$key,'label'=>$label,'amount_minor'=>$amount-$discount,'gross_minor'=>$amount,'discount_minor'=>$discount];
                }
            }
            foreach ($arrangements['schedules'] as $schedule) {
                $key=$schedule['charge_key'];
                $firstKey='installment:'.$schedule['id'].':1';
                $fromOrigin=$schedule['origin_bill_id']!==null && ($used[$key] ?? null)!==true
                    && (int)($used[$key] ?? 0)===(int)$schedule['origin_bill_id'];
                if (isset($used[$key]) && !isset($used[$firstKey]) && !$fromOrigin) {
                    $excluded[]=self::STRUCTURE_FEES[$schedule['component']].' already charged outside its installment schedule';
                    continue;
                }
                $missingEarlier=false;
                foreach ($schedule['installments'] as $index=>$part) {
                    $lineKey='installment:'.$schedule['id'].':'.($index+1);
                    if ($part['period']<$period && !isset($used[$lineKey])) $missingEarlier=true;
                    if ($part['period']!==$period || isset($used[$lineKey])) continue;
                    if ($missingEarlier) $scheduleIssue='Apply the earlier installment before billing this month.';
                    if ($index===0 && !$fromOrigin) $additionalClaims[]=$key;
                    $items[]=['key'=>$lineKey,'label'=>self::STRUCTURE_FEES[$schedule['component']].' · installment '.($index+1).'/'.count($schedule['installments']),
                        'amount_minor'=>(int)$part['amount_minor']];
                }
            }
            $total=array_sum(array_column($items,'amount_minor'));
            $issue=$total<0 ? 'The applicable credit exceeds the eligible charges. Review the structure before billing.' : $scheduleIssue;
            if ($bill===false && !isset($scheduled['annual:'.$year]) && !isset($used['annual:'.$year]) && (int)($rate['annual_minor'] ?? 0)>0) {
                $firstAssignment->execute([$id,$year]);
                $assignmentStart=(string)$firstAssignment->fetchColumn();
                $start=$student['enrollment_start'] ? max($assignmentStart,substr($student['enrollment_start'],0,7).'-01') : $assignmentStart;
                for ($month=new DateTimeImmutable($start); $month->format('Y-m-d')<$period; $month=$month->modify('+1 month')) {
                    $earlier=$month->format('Y-m-d');
                    $priorPeriods[$earlier] ??= [$this->feePlanCatalog($year,$earlier),$this->effectiveStudentFeePlans($year,$earlier),
                        array_fill_keys(array_column($this->registerBillingRoster($year,$earlier,null,null),'id'),true)];
                    [$earlierPlans,$earlierAssignments,$earlierRoster]=$priorPeriods[$earlier];
                    $earlierPlan=$earlierAssignments[$id]['plan_id'] ?? null;
                    if (!isset($earlierRoster[$id]) || (int)($earlierPlans[$earlierPlan]['fees']['annual_minor'] ?? 0)<=0) continue;
                    $already->execute([$id,$earlier]);
                    if ($already->fetchColumn()===false) {
                        $issue='Apply the annual charge in '.substr($earlier,0,7).' before billing this month.';
                        break;
                    }
                }
            }
            $rows[]=$student+['existing_bill'=>$bill ?: null,'missing_rate'=>$rate===null && !$items,'items'=>$items,'additional_claims'=>$additionalClaims,
                'total_minor'=>$total,'excluded'=>$excluded,'rate_revision'=>$plan['rate_revision'] ?? '',
                'fee_plan_id'=>$plan['id'] ?? null,'fee_plan_code'=>$plan['code'] ?? null,'fee_plan_name'=>$plan['name'] ?? null,
                'assignment_revision'=>$assignment['revision'] ?? '',
                'fine_policy_minor'=>(int)($rate['fine_minor'] ?? 0),'billing_issue'=>$issue,
                'eligible'=>$bill===false && $items && $total>=0 && $issue===null];
        }
        return $rows;
    }

    private function studentFeeRegister(string $method, array $parts): void
    {
        $actor=Auth::requireRole('accounts');
        $action=$parts[1] ?? '';
        if($method==='GET' && $action==='photo'){
            $this->studentPhoto($this->positiveId($_GET['student_id'] ?? null,'Student'));
        }
        if($method==='GET' && $action==='proof'){
            $query=$this->db->prepare('SELECT evidence_mime,evidence_blob FROM student_fee_receipts WHERE id=?');
            $query->execute([$this->positiveId($_GET['id'] ?? null,'Receipt')]);$proof=$query->fetch();
            if(!$proof)throw new HttpError(404,'Payment proof not found.');
            header('Content-Type: '.$proof['evidence_mime']);header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: sandbox");
            echo $proof['evidence_blob'];exit;
        }
        if($method==='GET' && $action==='history'){
            $student=$this->positiveId($_GET['student_id'] ?? null,'Student');
            $query=$this->db->prepare('SELECT r.id,r.amount_minor,r.paid_on,r.method,r.reference,r.allocations,r.recorded_at,r.reversed_at,r.reversal_reason,
                u.display_name AS recorded_by FROM student_fee_receipts r JOIN users u ON u.id=r.recorded_by WHERE r.student_id=? ORDER BY r.id DESC');
            $query->execute([$student]);
            $bills=$this->registerBills($student,'9999-12-01');
            $receipts=$query->fetchAll();
            $schedules=$this->db->prepare('SELECT id,origin_bill_id,component,installments FROM student_fee_installment_plans WHERE student_id=? AND origin_bill_id IS NOT NULL ORDER BY id');
            $schedules->execute([$student]);
            $plans=$schedules->fetchAll();
            foreach ($plans as &$plan) $plan['installments']=json_decode($plan['installments'],true,32,JSON_THROW_ON_ERROR);
            unset($plan);
            Http::json(['receipts'=>$receipts,'bills'=>$bills,'rescheduled'=>$plans]);
        }
        $body=$method==='GET'?$_GET:Http::body();
        $period=$this->voucherPeriod($body['month'] ?? date('Y-m'));
        $year=$this->positiveId($body['academic_year_id'] ?? ($this->activeYear()['id'] ?? null),'Academic year');
        $section=empty($body['section_id'])?null:$this->positiveId($body['section_id'],'Section');
        $class=empty($body['class_id'])?null:$this->positiveId($body['class_id'],'Class');
        if ($method==='GET' && $action==='payment-quote') {
            $student=$this->positiveId($body['student_id'] ?? null,'Student');
            $paidOn=$this->registerPaymentDate($body['paid_on'] ?? null);
            $bills=$this->registerBills($student,$period,$paidOn);
            $lines=$this->registerOpenLines($bills);
            Http::json(['balance_minor'=>array_sum(array_column($bills,'balance_minor')),'lines'=>$lines,
                'revision'=>hash('sha256',json_encode($lines,JSON_THROW_ON_ERROR))]);
        }
        if($method==='GET' && $action===''){
            $rows=[];
            $plans=$this->feePlanCatalog($year,$period);$assignments=$this->effectiveStudentFeePlans($year,$period);
            $receipts=$this->db->prepare('SELECT student_id,SUM(amount_minor) AS received FROM student_fee_receipts
                WHERE reversed_at IS NULL AND paid_on>=? AND paid_on<DATE_ADD(?,INTERVAL 1 MONTH) GROUP BY student_id');
            $receipts->execute([$period,$period]);$receivedByStudent=$receipts->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach($this->registerBillingRoster($year,$period,$section,$class,true) as $student){
                $assignment=$assignments[(int)$student['id']] ?? null;
                $plan=$assignment ? ($plans[(int)$assignment['plan_id']] ?? null) : null;
                $bills=$this->registerBills((int)$student['id'],$period);$current=0;$arrears=0;$balance=0;$hasCurrent=false;$partial=false;
                foreach($bills as $bill){
                    $balance+=$bill['balance_minor'];
                    if($bill['balance_minor']>0 && (int)$bill['paid_minor']>0)$partial=true;
                    if($bill['period']===$period){$current+=(int)$bill['total_minor']+$bill['effective_fine_minor'];$hasCurrent=true;}
                    else $arrears+=$bill['balance_minor'];
                }
                $rows[]=$student+['fee_plan_code'=>$plan['code'] ?? null,'fee_plan_name'=>$plan['name'] ?? null,
                    'bills'=>$bills,'charges_minor'=>$current,'arrears_minor'=>$arrears,'received_minor'=>(int)($receivedByStudent[$student['id']] ?? 0),
                    'balance_minor'=>$balance,'status'=>!$hasCurrent?'not_applied':($balance===0?'paid':($partial?'partial':'unpaid'))];
            }
            Http::json(['students'=>$rows,'academic_years'=>$this->db->query('SELECT id,name,status FROM academic_years ORDER BY id DESC')->fetchAll(),
                'sections'=>$this->db->query('SELECT s.id,s.class_id,s.name,c.name AS class_name FROM sections s JOIN classes c ON c.id=s.class_id ORDER BY c.sort_order,s.name')->fetchAll(),
                'academic_year_id'=>$year,'month'=>substr($period,0,7)]);
        }
        if($method!=='POST')throw new HttpError(405,'Fee register action unavailable.');
        if(in_array($action,['preview','apply'],true)){
            $due=$this->nullableDate($body['due_on'] ?? null);
            if(!$due||$due<$period)throw new HttpError(422,'Choose a deadline on or after the first day of the fee month.');
            if ($action==='apply') $this->db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->db->beginTransaction();
            try{
                $this->lockFeePlanYear($year,$period);
                $rows=$this->registerProposal($year,$period,$section,$class);
                $hash=hash('sha256',json_encode([$year,$period,$class,$section,$due,$rows],JSON_THROW_ON_ERROR));
                if($action==='preview'){$this->db->commit();Http::json(['rows'=>$rows,'revision'=>$hash]);}
                if(!is_string($body['revision']??null)||!hash_equals($hash,$body['revision']))throw new HttpError(409,'The roster, rates or charges changed. Preview again.');
                $count=0;
                // Admissions and the fee register use the same student lock when issuing charges.
                $studentIds=array_column(array_filter($rows,static fn($row)=>$row['eligible']),'id');
                sort($studentIds,SORT_NUMERIC);
                $lockStudents=$this->db->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');
                foreach ($studentIds as $studentId) $lockStudents->execute([$studentId]);
                if ($rows!==$this->registerProposal($year,$period,$section,$class)) throw new HttpError(409,'The roster, rates or charges changed. Preview again.');
                foreach($rows as $row){
                    if(!$row['eligible'])continue;
                    $this->db->prepare('INSERT INTO student_fee_bills(student_id,academic_year_id,period,due_on,items,total_minor,created_by,fee_plan_id,fee_plan_code,fee_plan_name,fee_plan_rate_revision,fee_plan_assignment_revision,late_fee_policy_minor)VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$row['id'],$year,$period,$due,json_encode($row['items'],JSON_THROW_ON_ERROR),$row['total_minor'],$actor['id'],
                            $row['fee_plan_id'],$row['fee_plan_code'],$row['fee_plan_name'],$row['rate_revision'],$row['assignment_revision'],$row['fine_policy_minor']]);
                    $id=(int)$this->db->lastInsertId();
                    foreach($row['items'] as $item)$this->db->prepare('INSERT INTO student_fee_claims(student_id,charge_key,bill_id)VALUES(?,?,?)')->execute([$row['id'],$item['key'],$id]);
                    foreach($row['additional_claims'] as $key)$this->db->prepare('INSERT INTO student_fee_claims(student_id,charge_key,bill_id)VALUES(?,?,?)')->execute([$row['id'],$key,$id]);
                    $count++;
                }
                if(!$count)throw new HttpError(409,'No new charges to apply. Review missing rates or existing charges.');
                $this->writeAudit($actor,'student_fees_applied','academic_year',(string)$year,['month'=>$period,'student_count'=>$count]);
                $this->db->commit();Http::json(['applied'=>$count]);
            }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        }
        if ($action==='reschedule-balance') $this->rescheduleFeeBalance($actor,$body);
        if(!in_array($action,['pay','reverse'],true))throw new HttpError(404,'Fee register action not found.');
        $student=$this->positiveId($body['student_id'] ?? null,'Student');
        $this->db->beginTransaction();
        try{
            $lock=$this->db->prepare('SELECT id FROM students WHERE id=? FOR UPDATE');$lock->execute([$student]);
            if(!$lock->fetchColumn())throw new HttpError(404,'Student not found.');
            if($action==='reverse'){
                $id=$this->positiveId($body['receipt_id']??null,'Receipt');$reason=$this->nullableString($body['reason']??null,1000);
                if(!$reason)throw new HttpError(422,'Enter a reason for reversing this payment.');
                $q=$this->db->prepare('SELECT * FROM student_fee_receipts WHERE id=? AND student_id=? FOR UPDATE');$q->execute([$id,$student]);$receipt=$q->fetch();
                if(!$receipt||$receipt['reversed_at'])throw new HttpError(409,'Receipt unavailable or already reversed.');
                foreach(json_decode($receipt['allocations'],true,32,JSON_THROW_ON_ERROR) as $allocation){
                    $this->db->prepare('UPDATE student_fee_bills SET paid_minor=paid_minor-? WHERE id=? AND student_id=?')->execute([$allocation['amount_minor'],$allocation['bill_id'],$student]);
                }
                $this->db->prepare('UPDATE student_fee_receipts SET reversed_by=?,reversed_at=UTC_TIMESTAMP(),reversal_reason=? WHERE id=?')->execute([$actor['id'],$reason,$id]);
                if ($receipt['method']==='one_bill' && $receipt['reference']!==null) {
                    $this->db->prepare('DELETE FROM one_bill_payment_references WHERE reference_key=? AND voucher_type="student_fee" AND voucher_id=?')
                        ->execute([$this->bankReferenceKey($receipt['reference']),$id]);
                }
                $remainingReceipts=$this->db->prepare('SELECT allocations FROM student_fee_receipts WHERE student_id=? AND reversed_at IS NULL');
                $remainingReceipts->execute([$student]);$remainingFines=[];
                foreach ($remainingReceipts->fetchAll(PDO::FETCH_COLUMN) as $json) {
                    foreach (json_decode($json,true,32,JSON_THROW_ON_ERROR) as $allocation) {
                        $billId=$allocation['bill_id'];
                        $remainingFines[$billId]=max($remainingFines[$billId] ?? 0,$allocation['fine_assessed_minor'] ?? 0);
                    }
                }
                $restoreFine=$this->db->prepare('UPDATE student_fee_bills SET fine_minor=? WHERE id=? AND student_id=? AND late_fee_policy_minor IS NOT NULL');
                foreach (json_decode($receipt['allocations'],true,32,JSON_THROW_ON_ERROR) as $allocation) {
                    $restoreFine->execute([$remainingFines[$allocation['bill_id']] ?? 0,$allocation['bill_id'],$student]);
                }
                $this->writeAudit($actor,'student_fee_payment_reversed','student_fee_receipt',(string)$id,['reason'=>$reason]);
                $this->db->commit();Http::json(['success'=>true]);
            }
            $key=$body['request_key']??'';if(!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new HttpError(422,'Reload the payment form.');
            $paidOn=$this->registerPaymentDate($body['paid_on']??null);
            $amount=$this->feeMinor($body['amount']??null);if($amount<=0)throw new HttpError(422,'Enter a positive payment amount.');
            $method=$body['method']??'';$reference=$this->nullableString($body['reference']??null,$method==='one_bill'?100:150);
            if(!in_array($method,['cash','bank_transfer','cheque','one_bill'],true)||($method!=='cash'&&!$reference))throw new HttpError(422,'Choose a payment method and enter its reference.');
            $q=$this->db->prepare('SELECT id,student_id,amount_minor,paid_on,method,reference,reversed_at,allocations FROM student_fee_receipts WHERE request_key=?');
            $q->execute([$key]);$retry=$q->fetch();
            if ($retry) {
                if ((int)$retry['student_id']!==$student || (int)$retry['amount_minor']!==$amount || $retry['paid_on']!==$paidOn
                    || $retry['method']!==$method || $retry['reference']!==$reference || $retry['reversed_at']!==null) {
                    throw new HttpError(409,'This payment request was already used. Open a fresh payment form.');
                }
                if (isset($body['charge_allocations'])) {
                    $original=[];$submitted=[];
                    foreach (json_decode($retry['allocations'],true,32,JSON_THROW_ON_ERROR) as $line) {
                        $original[$line['bill_id'].':'.($line['line_key'] ?? '')]=(int)$line['amount_minor'];
                    }
                    if (!is_array($body['charge_allocations'])) throw new HttpError(422,'Enter valid fee allocations.');
                    foreach ($body['charge_allocations'] as $line) {
                        if (!is_array($line) || !is_string($line['key'] ?? null)) throw new HttpError(422,'Enter valid fee allocations.');
                        $lineId=$this->positiveId($line['bill_id'] ?? null,'Bill').':'.$line['key'];
                        $submitted[$lineId]=$this->feeMinor($line['amount'] ?? null);
                    }
                    if ($original!=$submitted || count($submitted)!==count($body['charge_allocations'])) throw new HttpError(409,'This receipt was already recorded with a different allocation.');
                }
                $remaining=array_sum(array_column($this->registerBills($student,$period),'balance_minor'));
                $this->db->commit();Http::json(['receipt_id'=>(int)$retry['id'],'already_recorded'=>true,'remaining_minor'=>$remaining]);
            }
            if ($reference!==null) {
                $duplicate=$this->db->prepare('SELECT id FROM student_fee_receipts WHERE student_id=? AND method=? AND reference=? AND reversed_at IS NULL LIMIT 1');
                $duplicate->execute([$student,$method,$reference]);
                if ($duplicate->fetchColumn()) throw new HttpError(409,'This payment reference is already recorded for the student.');
            }
            if ($method==='one_bill') {
                try { $this->claimOneBillPayment($actor,'student_fee',0,$reference); }
                catch (PDOException $error) {
                    if ($error->getCode()==='23000') throw new HttpError(409,'This 1Bill reference has already been recorded.');
                    throw $error;
                }
            }
            [$mime,$proof]=$this->receiptEvidence($body);if(!$mime||!$proof)throw new HttpError(422,'Attach payment proof before recording the payment.');
            if($mime!=='application/pdf'&&!@getimagesizefromstring($proof))throw new HttpError(422,'The payment image is invalid.');
            $bills=$this->registerBills($student,$period,$paidOn);$balance=array_sum(array_column($bills,'balance_minor'));
            if(($body['expected_balance_minor']??null)!==$balance)throw new HttpError(409,'The balance changed. Reload the register and review payment again.');
            if($amount>$balance)throw new HttpError(422,'Payment cannot exceed the outstanding balance.');
            $lines=$this->registerOpenLines($bills);
            $selected=$body['charge_allocations'] ?? null;
            if ($selected!==null) {
                $revision=hash('sha256',json_encode($lines,JSON_THROW_ON_ERROR));
                if (!is_string($body['charge_revision'] ?? null) || !hash_equals($revision,$body['charge_revision'])) throw new HttpError(409,'Charge balances changed. Reload the payment form.');
                if (!is_array($selected) || !$selected || !array_is_list($selected)) throw new HttpError(422,'Select at least one fee line.');
                $available=[];
                foreach ($lines as $line) $available[$line['bill_id'].':'.$line['key']]=$line;
                $chosen=[];
                foreach ($selected as $entry) {
                    if (!is_array($entry) || !is_string($entry['key'] ?? null)) throw new HttpError(422,'Select a valid fee line.');
                    $lineId=$this->positiveId($entry['bill_id'] ?? null,'Bill').':'.$entry['key'];
                    $line=$available[$lineId] ?? null;
                    $allocated=$this->feeMinor($entry['amount'] ?? null);
                    if (!$line || isset($chosen[$lineId]) || $allocated>$line['balance_minor']) throw new HttpError(422,'Each allocation must fit the remaining balance of a distinct fee line.');
                    $chosen[$lineId]=$line+['allocated'=>$allocated];
                }
                if (array_sum(array_column($chosen,'allocated'))!==$amount) throw new HttpError(422,'Allocated amounts must equal the payment received.');
                $lines=array_values($chosen);
            }
            $left=$amount;$allocations=[];$billById=array_column($bills,null,'id');
            $updateBill=$this->db->prepare('UPDATE student_fee_bills SET fine_minor=?,paid_minor=paid_minor+? WHERE id=?');
            foreach($lines as $line){
                if(!$left)break;
                $bill=$billById[$line['bill_id']];
                $allocated=$line['allocated'] ?? min($left,$line['balance_minor']);$left-=$allocated;
                $updateBill->execute([$bill['effective_fine_minor'],$allocated,$bill['id']]);
                $assessed=$paidOn>$bill['due_on'] && (int)$bill['paid_minor']<(int)$bill['total_minor']
                    ? (int)($bill['late_fee_policy_minor'] ?? 50000) : 0;
                $allocations[]=['bill_id'=>(int)$bill['id'],'period'=>$bill['period'],'line_key'=>$line['key'],'label'=>$line['label'],
                    'amount_minor'=>$allocated,'fine_assessed_minor'=>$assessed];
            }
            if ($left) throw new HttpError(409,'The fee lines could not cover this payment. Reload and review the balance.');
            $this->db->prepare('INSERT INTO student_fee_receipts(student_id,amount_minor,paid_on,method,reference,request_key,evidence_mime,evidence_blob,allocations,recorded_by)VALUES(?,?,?,?,?,?,?,?,?,?)')
                ->execute([$student,$amount,$paidOn,$method,$reference,$key,$mime,$proof,json_encode($allocations,JSON_THROW_ON_ERROR),$actor['id']]);
            $id=(int)$this->db->lastInsertId();
            if ($method==='one_bill') $this->db->prepare('UPDATE one_bill_payment_references SET voucher_id=? WHERE reference_key=?')->execute([$id,$this->bankReferenceKey($reference)]);
            $remaining=array_sum(array_column($this->registerBills($student,$period),'balance_minor'));
            $this->writeAudit($actor,'student_fee_payment_recorded','student_fee_receipt',(string)$id,['student_id'=>$student,'amount_minor'=>$amount,'remaining_minor'=>$remaining]);
            $this->db->commit();Http::json(['receipt_id'=>$id,'remaining_minor'=>$remaining]);
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }

    private function registerPaymentDate(mixed $value): string
    {
        $date=$this->nullableDate($value);
        if (!$date || $date>date('Y-m-d')) throw new HttpError(422,'Enter a payment date up to today.');
        return $date;
    }
}
