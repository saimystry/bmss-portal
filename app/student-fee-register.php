<?php
declare(strict_types=1);

trait StudentFeeRegister
{
    private function registerBills(int $student, string $period): array
    {
        $query = $this->db->prepare('SELECT * FROM student_fee_bills WHERE student_id=? AND period<=? ORDER BY period,id');
        $query->execute([$student,$period]);
        return array_map(function(array $bill): array {
            $bill['items'] = json_decode($bill['items'],true,32,JSON_THROW_ON_ERROR);
            $late = $bill['due_on'] < date('Y-m-d') && (int)$bill['paid_minor'] < (int)$bill['total_minor'];
            $bill['effective_fine_minor'] = max((int)$bill['fine_minor'], $late ? 50000 : 0);
            $bill['balance_minor'] = (int)$bill['total_minor'] + $bill['effective_fine_minor'] - (int)$bill['paid_minor'];
            return $bill;
        }, $query->fetchAll());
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

    private function registerProposal(int $year, string $period, ?int $section, ?int $class = null): array
    {
        $load = function(string $table, string $key, bool $defaults) use($year,$period): array {
            $condition = $defaults ? 'period<=?' : 'period=?';
            $query=$this->db->prepare("SELECT * FROM $table WHERE academic_year_id=? AND $condition ORDER BY period");
            $query->execute([$year,$period]);$rows=[];
            foreach($query->fetchAll() as $row) $rows[(int)$row[$key]]=$row;
            return $rows;
        };
        $classes=$load('class_fee_structures','class_id',false);
        $sections=$load('section_fee_structures','section_id',false);
        $classDefaults=$load('class_fee_defaults','class_id',true);
        $sectionDefaults=$load('section_fee_defaults','section_id',true);
        $roster=$this->registerRoster($year,$section,$class);$rows=[];
        $already=$this->db->prepare('SELECT id FROM student_fee_bills WHERE student_id=? AND period=?');
        $claims=$this->db->prepare('SELECT charge_key FROM student_fee_claims WHERE student_id=?');
        $admission=$this->db->prepare('SELECT f.line_items,f.tuition_period,COALESCE(e.academic_year_id,a.academic_year_id) AS academic_year_id FROM admission_fee_challans f
            LEFT JOIN student_enrollments e ON e.id=f.enrollment_id
            LEFT JOIN admission_applications a ON a.id=f.application_id
            WHERE (e.student_id=? OR a.student_id=?) AND f.state IN ("issued","paid")');
        foreach($roster as $student){
            $id=(int)$student['id'];$already->execute([$id,$period]);$bill=$already->fetchColumn();
            $rate=$sections[(int)$student['section_id']] ?? $sectionDefaults[(int)$student['section_id']]
                ?? $classes[(int)$student['class_id']] ?? $classDefaults[(int)$student['class_id']] ?? null;
            $items=[];$used=[];$excluded=[];
            $claims->execute([$id]);$used=array_fill_keys($claims->fetchAll(PDO::FETCH_COLUMN),true);
            $admission->execute([$id,$id]);
            foreach($admission->fetchAll() as $existing){
                foreach(json_decode($existing['line_items'] ?? '[]',true,32,JSON_THROW_ON_ERROR) as $item){
                    if ((int)($item['amount_minor'] ?? 0)<=0) continue;
                    $head=$this->feeCategory((string)($item['label'] ?? ''));
                    if(in_array($head,['registration','admission','security'],true)) $used[$head]=true;
                    if($head==='annual' && (int)$existing['academic_year_id']===$year)$used['annual:'.$year]=true;
                    if($head==='tuition' && $existing['tuition_period']===$period)$used['tuition:'.$period]=true;
                }
            }
            if($rate){
                foreach(self::STRUCTURE_FEES as $head=>$label){
                    if(in_array($head,['arrears','fine'],true))continue;
                    $amount=(int)$rate[$head.'_minor'];if(!$amount)continue;
                    $key=match($head){'registration','admission','security'=>$head,'annual'=>'annual:'.$year,default=>$head.':'.$period};
                    if(isset($used[$key])){$excluded[]=$label.' already charged';continue;}
                    $items[]=['key'=>$key,'label'=>$label,'amount_minor'=>$amount];
                }
            }
            $total=array_sum(array_column($items,'amount_minor'));
            $rows[]=$student+['existing_bill'=>$bill ?: null,'missing_rate'=>$rate===null,'items'=>$items,
                'total_minor'=>$total,'excluded'=>$excluded,'rate_revision'=>$rate['revision'] ?? '',
                'eligible'=>$bill===false && $rate!==null && $total>0];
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
            Http::json(['receipts'=>$query->fetchAll(),'bills'=>$this->registerBills($student,'9999-12-01')]);
        }
        $body=$method==='GET'?$_GET:Http::body();
        $period=$this->voucherPeriod($body['month'] ?? date('Y-m'));
        $year=$this->positiveId($body['academic_year_id'] ?? ($this->activeYear()['id'] ?? null),'Academic year');
        $section=empty($body['section_id'])?null:$this->positiveId($body['section_id'],'Section');
        $class=empty($body['class_id'])?null:$this->positiveId($body['class_id'],'Class');
        if($method==='GET' && $action===''){
            $rows=[];
            foreach($this->registerRoster($year,$section,$class) as $student){
                $bills=$this->registerBills((int)$student['id'],$period);$current=0;$arrears=0;$received=0;$balance=0;$hasCurrent=false;$partial=false;
                foreach($bills as $bill){
                    $balance+=$bill['balance_minor'];
                    if($bill['balance_minor']>0 && (int)$bill['paid_minor']>0)$partial=true;
                    if($bill['period']===$period){$current+=(int)$bill['total_minor']+$bill['effective_fine_minor'];$received+=(int)$bill['paid_minor'];$hasCurrent=true;}
                    else $arrears+=$bill['balance_minor'];
                }
                $rows[]=$student+['bills'=>$bills,'charges_minor'=>$current,'arrears_minor'=>$arrears,'received_minor'=>$received,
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
            $this->db->beginTransaction();
            try{
                $lock=$this->db->prepare('SELECT status FROM academic_years WHERE id=? FOR UPDATE');$lock->execute([$year]);
                if(!in_array($lock->fetchColumn(),['active','planned'],true))throw new HttpError(409,'Choose an active or planned academic year.');
                $rows=$this->registerProposal($year,$period,$section,$class);
                $hash=hash('sha256',json_encode([$year,$period,$class,$section,$due,$rows],JSON_THROW_ON_ERROR));
                if($action==='preview'){$this->db->commit();Http::json(['rows'=>$rows,'revision'=>$hash]);}
                if(!is_string($body['revision']??null)||!hash_equals($hash,$body['revision']))throw new HttpError(409,'The roster, rates or charges changed. Preview again.');
                $count=0;
                foreach($rows as $row){
                    if(!$row['eligible'])continue;
                    $this->db->prepare('SELECT id FROM students WHERE id=? FOR UPDATE')->execute([$row['id']]);
                    $this->db->prepare('INSERT INTO student_fee_bills(student_id,academic_year_id,period,due_on,items,total_minor,created_by)VALUES(?,?,?,?,?,?,?)')
                        ->execute([$row['id'],$year,$period,$due,json_encode($row['items'],JSON_THROW_ON_ERROR),$row['total_minor'],$actor['id']]);
                    $id=(int)$this->db->lastInsertId();
                    foreach($row['items'] as $item)$this->db->prepare('INSERT INTO student_fee_claims(student_id,charge_key,bill_id)VALUES(?,?,?)')->execute([$row['id'],$item['key'],$id]);
                    $count++;
                }
                if(!$count)throw new HttpError(409,'No new charges to apply. Review missing rates or existing charges.');
                $this->writeAudit($actor,'student_fees_applied','academic_year',(string)$year,['month'=>$period,'student_count'=>$count]);
                $this->db->commit();Http::json(['applied'=>$count]);
            }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
        }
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
                $this->writeAudit($actor,'student_fee_payment_reversed','student_fee_receipt',(string)$id,['reason'=>$reason]);
                $this->db->commit();Http::json(['success'=>true]);
            }
            $key=$body['request_key']??'';if(!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new HttpError(422,'Reload the payment form.');
            $q=$this->db->prepare('SELECT id,student_id FROM student_fee_receipts WHERE request_key=?');$q->execute([$key]);$retry=$q->fetch();
            if($retry){if((int)$retry['student_id']!==$student)throw new HttpError(409,'Payment request already used.');$this->db->commit();Http::json(['receipt_id'=>(int)$retry['id'],'already_recorded'=>true]);}
            $paidOn=$this->nullableDate($body['paid_on']??null);
            if(!$paidOn||$paidOn>date('Y-m-d'))throw new HttpError(422,'Enter a payment date up to today.');
            $amount=$this->feeMinor($body['amount']??null);if($amount<=0)throw new HttpError(422,'Enter a positive payment amount.');
            $method=$body['method']??'';$reference=$this->nullableString($body['reference']??null,150);
            if(!in_array($method,['cash','bank_transfer','cheque','one_bill'],true)||($method!=='cash'&&!$reference))throw new HttpError(422,'Choose a payment method and enter its reference.');
            [$mime,$proof]=$this->receiptEvidence($body);if(!$mime||!$proof)throw new HttpError(422,'Attach payment proof before recording the payment.');
            if($mime!=='application/pdf'&&!@getimagesizefromstring($proof))throw new HttpError(422,'The payment image is invalid.');
            $bills=$this->registerBills($student,$period);$balance=array_sum(array_column($bills,'balance_minor'));
            if(($body['expected_balance_minor']??null)!==$balance)throw new HttpError(409,'The balance changed. Reload the register and review payment again.');
            if($amount>$balance)throw new HttpError(422,'Payment cannot exceed the outstanding balance.');
            $left=$amount;$allocations=[];
            foreach($bills as $bill){
                if(!$left)break;if($bill['balance_minor']<=0)continue;
                $allocated=min($left,$bill['balance_minor']);$left-=$allocated;
                $this->db->prepare('UPDATE student_fee_bills SET fine_minor=?,paid_minor=paid_minor+? WHERE id=?')->execute([$bill['effective_fine_minor'],$allocated,$bill['id']]);
                $allocations[]=['bill_id'=>(int)$bill['id'],'period'=>$bill['period'],'amount_minor'=>$allocated];
            }
            $this->db->prepare('INSERT INTO student_fee_receipts(student_id,amount_minor,paid_on,method,reference,request_key,evidence_mime,evidence_blob,allocations,recorded_by)VALUES(?,?,?,?,?,?,?,?,?,?)')
                ->execute([$student,$amount,$paidOn,$method,$reference,$key,$mime,$proof,json_encode($allocations,JSON_THROW_ON_ERROR),$actor['id']]);
            $id=(int)$this->db->lastInsertId();$this->writeAudit($actor,'student_fee_payment_recorded','student_fee_receipt',(string)$id,['student_id'=>$student,'amount_minor'=>$amount,'remaining_minor'=>$balance-$amount]);
            $this->db->commit();Http::json(['receipt_id'=>$id,'remaining_minor'=>$balance-$amount]);
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
