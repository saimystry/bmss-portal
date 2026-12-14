<?php
declare(strict_types=1);

trait FeeArrangements
{
    private function feeChargeKey(string $component, int $year, string $period): string
    {
        return match ($component) {
            'registration','admission','security' => $component,
            'annual' => 'annual:'.$year,
            default => $component.':'.$period,
        };
    }

    private function feeArrangements(int $year, int $student): array
    {
        $discounts=$this->db->prepare('SELECT * FROM student_fee_discounts WHERE academic_year_id=? AND student_id=? ORDER BY starts_on,id');
        $discounts->execute([$year,$student]);
        $schedules=$this->db->prepare('SELECT p.*,(EXISTS(SELECT 1 FROM student_fee_claims c WHERE c.student_id=p.student_id
            AND c.charge_key LIKE CONCAT("installment:",p.id,":%")) OR EXISTS(SELECT 1 FROM student_fee_bills b
            WHERE b.student_id=p.student_id AND b.period=p.source_period)) AS billed
            FROM student_fee_installment_plans p WHERE p.academic_year_id=? AND p.student_id=? ORDER BY p.source_period,p.id');
        $schedules->execute([$year,$student]);
        $plans=$schedules->fetchAll();
        foreach ($plans as &$plan) $plan['installments']=json_decode($plan['installments'],true,32,JSON_THROW_ON_ERROR);
        unset($plan);
        return ['discounts'=>$discounts->fetchAll(),'schedules'=>$plans];
    }

    private function feeDiscountFor(array $discounts, string $component, string $period, int $gross): int
    {
        foreach ($discounts as $discount) {
            if ($discount['component']!==$component || $discount['starts_on']>$period || ($discount['ends_on']!==null && $discount['ends_on']<$period)) continue;
            $value=(int)$discount['value_minor'];
            return $discount['kind']==='fixed' ? min($gross,$value) : intdiv($gross*$value+5000,10000);
        }
        return 0;
    }

    private function feeArrangementAction(array $actor, string $method): void
    {
        $body=$method==='GET'?$_GET:Http::body();
        $student=$this->positiveId($body['student_id'] ?? null,'Student');
        $year=$this->positiveId($body['academic_year_id'] ?? null,'Academic year');
        $components=array_diff_key(self::STRUCTURE_FEES,array_flip(['adjustment','arrears','fine']));
        if ($method==='GET') {
            $period=$this->voucherPeriod($body['month'] ?? null);
            $available=[];
            foreach ($this->registerProposal($year,$period,null,null,$student) as $row) {
                if (!$row['existing_bill'] && !$row['billing_issue']) $available=array_column($row['items'],'amount_minor','key');
            }
            $amounts=[];
            foreach ($components as $component=>$label) $amounts[$component]=$available[$this->feeChargeKey($component,$year,$period)] ?? 0;
            $arrangements=$this->feeArrangements($year,$student);
            $bill=$this->discountBill($student,$year,$period);
            $revisionLines=[];
            if ($bill && (int)$bill['paid_minor']===0) {
                $items=array_column(json_decode($bill['items'],true,32,JSON_THROW_ON_ERROR),null,'key');
                foreach ($components as $component=>$label) {
                    $line=$items[$this->feeChargeKey($component,$year,$period)] ?? null;
                    if (!$line) continue;
                    $gross=(int)($line['gross_minor'] ?? $line['amount_minor']);
                    if ($gross>0 && empty($line['rescheduled_minor'])) $revisionLines[$component]=['gross_minor'=>$gross,'net_minor'=>(int)$line['amount_minor']];
                }
            }
            foreach ($arrangements['discounts'] as &$discount) {
                $discount['bill_update']=$this->discountBillChange($bill,$discount,$period);
            }
            unset($discount);
            Http::json($arrangements+['components'=>$components,'available_minor'=>$amounts,
                'has_existing_bill'=>$bill!==null,'existing_bill_has_payment'=>$bill && (int)$bill['paid_minor']>0,
                'revision_lines'=>$revisionLines,'bill_revision'=>$bill?$this->feeBillRevision($bill):null]);
        }
        if ($method!=='POST' && $method!=='DELETE') throw new HttpError(405,'Fee arrangement operation is unavailable.');
        $kind=$body['arrangement'] ?? '';
        $billAction=in_array($kind,['apply_discount','revise_discount','revise_installments'],true);
        if (!in_array($kind,['discount','installments'],true) && !($billAction && $method==='POST')) throw new HttpError(422,'Choose a valid fee arrangement action.');
        $period=$this->voucherPeriod($body['month'] ?? null);
        $this->db->beginTransaction();
        try {
            $this->lockFeePlanYear($year,$period);
            $this->db->prepare('SELECT id FROM students WHERE id=? FOR UPDATE')->execute([$student]);
            $enrollment=$this->db->prepare('SELECT id FROM student_enrollments WHERE student_id=? AND academic_year_id=? AND status="active"');
            $enrollment->execute([$student,$year]);
            if (!$enrollment->fetchColumn()) throw new HttpError(422,'Choose a student enrolled in this year.');
            $arrangements=$this->feeArrangements($year,$student);
            if (in_array($kind,['revise_discount','revise_installments'],true)) {
                $component=$body['component'] ?? '';
                if (!is_string($component)||!isset($components[$component])) throw new HttpError(422,'Choose a fee component.');
                $reason=$this->nullableString($body['reason'] ?? null,500);
                if ($reason===null) throw new HttpError(422,'Enter the reason for revising this bill.');
                $result=$this->reviseUnpaidFeeBill($actor,$student,$year,$period,$component,$kind,$reason,$body);
                $this->db->commit();
                Http::json($result);
            }
            if ($kind==='apply_discount') {
                $id=$this->positiveId($body['id'] ?? null,'Discount');
                $discount=array_column($arrangements['discounts'],null,'id')[$id] ?? null;
                if (!$discount) throw new HttpError(404,'Discount was not found.');
                $bill=$this->discountBill($student,$year,$period,true);
                $change=$this->discountBillChange($bill,$discount,$period);
                if (!$change) throw new HttpError(409,'No additional discount can be applied to this unpaid bill. Refresh and review the bill.');
                if (($body['expected_reduction_minor'] ?? null)!==$change['reduction_minor']) throw new HttpError(409,'The discount amount changed. Refresh and review the bill.');
                $this->writeDiscountToBill($actor,$bill,$discount,$change);
                $this->db->commit();
                Http::json(['success'=>true,'reduction_minor'=>$change['reduction_minor']]);
            }
            if ($method==='DELETE') {
                $id=$this->positiveId($body['id'] ?? null,'Arrangement');
                $table=$kind==='discount'?'student_fee_discounts':'student_fee_installment_plans';
                $found=false;
                foreach ($arrangements[$kind==='discount'?'discounts':'schedules'] as $row) {
                    if ((int)$row['id']!==$id) continue;
                    if (!empty($row['billed'])) throw new HttpError(409,'The source month or an installment has already been billed. The schedule is locked.');
                    $found=true;
                }
                if (!$found) throw new HttpError(404,'Fee arrangement was not found.');
                $this->db->prepare("DELETE FROM $table WHERE id=? AND student_id=? AND academic_year_id=?")->execute([$id,$student,$year]);
            } else {
                $component=$body['component'] ?? '';
                if (!is_string($component)||!isset($components[$component])) throw new HttpError(422,'Choose a fee component.');
                $reason=$this->nullableString($body['reason'] ?? null,500);
                if ($reason===null) throw new HttpError(422,'Enter the reason for this arrangement.');
                $id=$kind==='discount' ? $this->saveStudentFeeDiscount($student,$year,$period,$component,$reason,$body,$arrangements,$actor)
                    : $this->saveStudentInstallments($student,$year,$period,$component,$reason,$body,$arrangements,$actor);
            }
            $this->writeAudit($actor,'student_fee_'.$kind.($method==='DELETE'?'_removed':'_saved'),'student',(string)$student,
                ['arrangement_id'=>$id,'academic_year_id'=>$year,'month'=>$period,'details'=>$body]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        Http::json(['success'=>true,'id'=>$id]);
    }

    private function discountBill(int $student,int $year,string $period,bool $lock=false): ?array
    {
        $query=$this->db->prepare('SELECT id,items,total_minor,paid_minor FROM student_fee_bills
            WHERE student_id=? AND academic_year_id=? AND period=?'.($lock?' FOR UPDATE':''));
        $query->execute([$student,$year,$period]);
        return $query->fetch() ?: null;
    }

    private function discountBillChange(?array $bill,array $discount,string $period): ?array
    {
        if (!$bill || (int)$bill['paid_minor']>0) return null;
        $items=json_decode($bill['items'],true,32,JSON_THROW_ON_ERROR);
        $key=$this->feeChargeKey($discount['component'],(int)$discount['academic_year_id'],$period);
        foreach ($items as $index=>$item) {
            if (($item['key'] ?? null)!==$key || !empty($item['rescheduled_minor'])) continue;
            $gross=(int)($item['gross_minor'] ?? $item['amount_minor']);
            $amount=$this->feeDiscountFor([$discount],$discount['component'],$period,$gross);
            $reduction=$amount-(int)($item['discount_minor'] ?? 0);
            if ($reduction<=0 || $reduction>(int)$bill['total_minor']) return null;
            $item['gross_minor']=$gross;
            $item['discount_minor']=$amount;
            $item['amount_minor']=$gross-$amount;
            return ['index'=>$index,'item'=>$item,'reduction_minor'=>$reduction,
                'old_line_minor'=>$gross-$amount+$reduction,'new_total_minor'=>(int)$bill['total_minor']-$reduction];
        }
        return null;
    }

    private function feeBillRevision(array $bill): string
    {
        return hash('sha256',json_encode([$bill['id'],$bill['items'],$bill['total_minor'],$bill['paid_minor']],JSON_THROW_ON_ERROR));
    }

    private function reviseUnpaidFeeBill(array $actor,int $student,int $year,string $period,string $component,string $kind,string $reason,array $body): array
    {
        $bill=$this->discountBill($student,$year,$period,true);
        if (!$bill || (int)$bill['paid_minor']!==0) throw new HttpError(409,'This action requires a generated bill with no payments recorded.');
        if (!is_string($body['bill_revision'] ?? null) || !hash_equals($this->feeBillRevision($bill),$body['bill_revision'])) {
            throw new HttpError(409,'The bill changed. Reopen the student’s fee arrangements.');
        }
        $items=json_decode($bill['items'],true,32,JSON_THROW_ON_ERROR);
        $key=$this->feeChargeKey($component,$year,$period);
        $index=array_search($key,array_column($items,'key'),true);
        if ($index===false) throw new HttpError(409,'This component is no longer a standalone charge on the bill.');
        $original=$items[$index];
        if (!empty($original['rescheduled_minor'])) throw new HttpError(409,'This charge has already been rescheduled.');
        $net=(int)$original['amount_minor'];
        $gross=(int)($original['gross_minor'] ?? $net);
        if ($gross<=0) throw new HttpError(422,'This line has no charge to revise.');
        $scheduleId=null;
        if ($kind==='revise_discount') {
            $type=$body['type'] ?? '';
            if (!in_array($type,['fixed','percent'],true)) throw new HttpError(422,'Choose a fixed amount or percentage.');
            $value=$this->monthlyMinor($body['value'] ?? null);
            if (!isset($body['value']) || $body['value']==='') throw new HttpError(422,'Enter the new discount amount. Use 0 to remove the discount.');
            if ($type==='percent' && $value>10000) throw new HttpError(422,'A percentage discount cannot exceed 100%.');
            if ($type==='fixed' && $value>$gross) throw new HttpError(422,'The discount cannot exceed the original charge.');
            $discount=$type==='fixed'?$value:intdiv($gross*$value+5000,10000);
            if ($gross-$discount===$net) throw new HttpError(422,'The bill already has this discount.');
            $items[$index]['gross_minor']=$gross;
            $items[$index]['discount_minor']=$discount;
            $items[$index]['amount_minor']=$gross-$discount;
        } else {
            if ($net<=0) throw new HttpError(422,'The charge has no balance to split.');
            $exists=$this->db->prepare('SELECT id FROM student_fee_installment_plans WHERE student_id=? AND charge_key=?');
            $exists->execute([$student,$key]);
            if ($exists->fetchColumn()) throw new HttpError(409,'This charge already has an installment schedule.');
            $installments=$this->validateFeeInstallments($student,$year,$period,$net,$body['installments'] ?? null,true);
            $scheduleId=$this->insertStudentInstallments($student,$year,$period,$component,$key,$gross,$gross-$net,$installments,$reason,$actor);
            $lineKey='installment:'.$scheduleId.':1';
            $items[$index]=['key'=>$lineKey,'label'=>self::STRUCTURE_FEES[$component].' · installment 1/'.count($installments),
                'amount_minor'=>$installments[0]['amount_minor']];
            $this->db->prepare('INSERT INTO student_fee_claims(student_id,charge_key,bill_id) VALUES(?,?,?)')->execute([$student,$lineKey,$bill['id']]);
        }
        $total=array_sum(array_column($items,'amount_minor'));
        if ($total<0 || $total>999999999) throw new HttpError(422,'The revised bill total is outside the allowed range. Review the bill’s other credits and charges.');
        $this->db->prepare('UPDATE student_fee_bills SET items=?,total_minor=? WHERE id=?')
            ->execute([json_encode($items,JSON_THROW_ON_ERROR),$total,$bill['id']]);
        $this->writeAudit($actor,'student_fee_bill_'.$kind,'student_fee_bill',(string)$bill['id'],[
            'student_id'=>$student,'period'=>$period,'component'=>$component,'reason'=>$reason,'before'=>$original,
            'after'=>$items[$index],'old_total_minor'=>(int)$bill['total_minor'],'new_total_minor'=>$total,'schedule_id'=>$scheduleId]);
        return ['success'=>true,'total_minor'=>$total];
    }

    private function writeDiscountToBill(array $actor,array $bill,array $discount,array $change): void
    {
        $items=json_decode($bill['items'],true,32,JSON_THROW_ON_ERROR);
        $items[$change['index']]=$change['item'];
        $this->db->prepare('UPDATE student_fee_bills SET items=?,total_minor=? WHERE id=?')
            ->execute([json_encode($items,JSON_THROW_ON_ERROR),$change['new_total_minor'],$bill['id']]);
        $this->writeAudit($actor,'student_fee_bill_discount_applied','student_fee_bill',(string)$bill['id'],[
            'student_id'=>(int)$discount['student_id'],'discount_id'=>(int)$discount['id'],'component'=>$discount['component'],
            'old_total_minor'=>(int)$bill['total_minor'],'new_total_minor'=>$change['new_total_minor'],
            'reduction_minor'=>$change['reduction_minor'],'source'=>$actor['source'] ?? 'accounts_workspace']);
    }

    private function saveStudentFeeDiscount(int $student,int $year,string $period,string $component,string $reason,array $body,array $arrangements,array $actor): int
    {
        $end=empty($body['through_month'])?null:$this->voucherPeriod($body['through_month']);
        if ($end!==null) {
            $this->lockFeePlanYear($year,$end);
            if ($end<$period) throw new HttpError(422,'End month must be on or after the start month.');
        }
        $kind=$body['type'] ?? '';
        if (!in_array($kind,['fixed','percent'],true)) throw new HttpError(422,'Choose a fixed amount or percentage.');
        $value=$this->feeMinor($body['value'] ?? null);
        if ($kind==='percent' && $value>10000) throw new HttpError(422,'A percentage discount cannot exceed 100%.');
        foreach ($arrangements['discounts'] as $discount) {
            if ($discount['component']===$component && ($discount['ends_on']===null || $discount['ends_on'] >= $period)
                && ($end===null || $discount['starts_on'] <= $end)) throw new HttpError(409,'This student already has an overlapping discount for that component.');
        }
        foreach ($arrangements['schedules'] as $schedule) {
            if ($schedule['component']===$component && $schedule['source_period'] >= $period && ($end===null || $schedule['source_period'] <= $end)) {
                throw new HttpError(409,'This fee already has an installment schedule. The schedule fixes the net amount when it is created.');
            }
        }
        $this->db->prepare('INSERT INTO student_fee_discounts(student_id,academic_year_id,component,starts_on,ends_on,kind,value_minor,reason,created_by)VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$student,$year,$component,$period,$end,$kind,$value,$reason,$actor['id']]);
        return (int)$this->db->lastInsertId();
    }

    private function saveStudentInstallments(int $student,int $year,string $period,string $component,string $reason,array $body,array $arrangements,array $actor): int
    {
        $key=$this->feeChargeKey($component,$year,$period);
        $assignment=$this->effectiveStudentFeePlans($year,$period)[$student] ?? null;
        $rate=$assignment ? ($this->feePlanCatalog($year,$period)[$assignment['plan_id']]['fees'] ?? null) : null;
        $gross=(int)($rate[$component.'_minor'] ?? 0);
        $discount=$this->feeDiscountFor($arrangements['discounts'],$component,$period,$gross);
        $net=$gross-$discount;
        if ($net<=0) throw new HttpError(422,'This component has no amount to split in the selected month.');
        $proposal=null;
        foreach ($this->registerProposal($year,$period,null,null,$student) as $row) $proposal=$row;
        $available=array_column($proposal['items'] ?? [],'key');
        if (!$proposal || $proposal['existing_bill'] || $proposal['billing_issue'] || !in_array($key,$available,true)) {
            throw new HttpError(409,'Choose an unbilled charge available in this student’s fee preview.');
        }
        $installments=$this->validateFeeInstallments($student,$year,$period,$net,$body['installments'] ?? null,false);
        return $this->insertStudentInstallments($student,$year,$period,$component,$key,$gross,$discount,$installments,$reason,$actor);
    }

    private function validateFeeInstallments(int $student,int $year,string $period,int $net,mixed $input,bool $reviseBill): array
    {
        $bill=$this->db->prepare('SELECT 1 FROM student_fee_bills WHERE student_id=? AND period=?');
        if (!is_array($input) || !array_is_list($input) || count($input)<2 || count($input)>24) throw new HttpError(422,'Enter 2 to 24 installment months.');
        $installments=[];$previous=null;
        foreach ($input as $part) {
            if (!is_array($part)) throw new HttpError(422,'Enter an installment month and amount.');
            $due=$this->voucherPeriod($part['month'] ?? null);
            if ($due<$period || ($previous!==null && $due<=$previous)) throw new HttpError(422,'Use distinct months in order, starting at or after the charge month.');
            $this->lockFeePlanYear($year,$due);
            $bill->execute([$student,$due]);
            if ($bill->fetchColumn() && !($reviseBill && $due===$period)) throw new HttpError(409,'A bill already exists for '.substr($due,0,7).'.');
            $installments[]=['period'=>$due,'amount_minor'=>$this->feeMinor($part['amount'] ?? null)];
            $previous=$due;
        }
        if ($reviseBill && $installments[0]['period']!==$period) throw new HttpError(422,'The first installment must be in the current bill month.');
        if (array_sum(array_column($installments,'amount_minor'))!==$net) throw new HttpError(422,'Installments must add up to PKR '.number_format($net/100,2,'.',',').' after discounts.');
        return $installments;
    }

    private function insertStudentInstallments(int $student,int $year,string $period,string $component,string $key,int $gross,int $discount,array $installments,string $reason,array $actor,?int $origin=null): int
    {
        $this->db->prepare('INSERT INTO student_fee_installment_plans(student_id,academic_year_id,component,source_period,charge_key,gross_minor,discount_minor,installments,reason,created_by,origin_bill_id)VALUES(?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$student,$year,$component,$period,$key,$gross,$discount,json_encode($installments,JSON_THROW_ON_ERROR),$reason,$actor['id'],$origin]);
        return (int)$this->db->lastInsertId();
    }

    private function rescheduleFeeBalance(array $actor,array $body): void
    {
        $student=$this->positiveId($body['student_id'] ?? null,'Student');
        $billId=$this->positiveId($body['bill_id'] ?? null,'Bill');
        $reason=$this->nullableString($body['reason'] ?? null,500);
        $key=$body['key'] ?? null;
        $month=$this->voucherPeriod($body['month'] ?? null);
        if ($reason===null || !is_string($key)) throw new HttpError(422,'Choose a fee line and enter a reason.');
        $source=$this->db->prepare('SELECT academic_year_id,period FROM student_fee_bills WHERE student_id=? AND id=?');
        $source->execute([$student,$billId]);
        $billScope=$source->fetch();
        if (!$billScope) throw new HttpError(404,'Fee bill not found.');
        $sourceYear=(int)$billScope['academic_year_id'];
        $year=$this->positiveId($body['academic_year_id'] ?? $sourceYear,'Academic year');
        if ($month<date('Y-m-01') || $month<=$billScope['period']) throw new HttpError(422,'Choose an unbilled month after the original bill and no earlier than this calendar month.');
        $this->db->beginTransaction();
        try {
            $this->lockFeePlanYear($year,$month);
            $this->db->prepare('SELECT id FROM students WHERE id=? FOR UPDATE')->execute([$student]);
            $enrollment=$this->db->prepare('SELECT 1 FROM student_enrollments WHERE student_id=? AND academic_year_id=?');
            $enrollment->execute([$student,$year]);
            if (!$enrollment->fetchColumn()) throw new HttpError(422,'Select an academic year that has a student enrollment.');
            $bills=array_column($this->registerBills($student,$billScope['period']),null,'id');
            $bill=$bills[$billId] ?? null;
            $line=$bill ? (array_column($bill['charge_lines'],null,'key')[$key] ?? null) : null;
            $component=strtok($key,':');
            $allowed=array_diff_key(self::STRUCTURE_FEES,array_flip(['adjustment','arrears','fine']));
            if (!$line || !isset($allowed[$component]) || $key!==$this->feeChargeKey($component,$sourceYear,$billScope['period'])
                || (int)$line['balance_minor']<=0 || !empty($line['rescheduled_minor'])) {
                throw new HttpError(409,'Choose an outstanding fee component that has not already been rescheduled.');
            }
            $balance=(int)$line['balance_minor'];
            if (($body['expected_balance_minor'] ?? null)!==$balance) throw new HttpError(409,'The outstanding fee changed. Refresh the student’s history.');
            $destination=$this->discountBill($student,$year,$month,true);
            if ($destination && (int)$destination['paid_minor']>0) throw new HttpError(409,'The first installment month already has a payment. Choose an unbilled month.');
            $parts=$this->validateFeeInstallments($student,$year,$month,$balance,$body['installments'] ?? null,true);
            $existing=$this->db->prepare('SELECT id FROM student_fee_installment_plans WHERE student_id=? AND charge_key=?');
            $existing->execute([$student,$key]);
            if ($existing->fetchColumn()) throw new HttpError(409,'This fee already has an installment schedule.');
            $claim=$this->db->prepare('SELECT bill_id FROM student_fee_claims WHERE student_id=? AND charge_key=?');
            $claim->execute([$student,$key]);
            if ((int)$claim->fetchColumn()!==$billId) throw new HttpError(409,'This fee’s original charge could not be verified.');
            $schedule=$this->insertStudentInstallments($student,$year,$billScope['period'],$component,$key,$balance,0,$parts,$reason,$actor,$billId);
            $items=$bill['items'];
            $index=array_search($key,array_column($items,'key'),true);
            if ($index===false) throw new HttpError(409,'The original charge no longer exists.');
            $items[$index]['amount_minor']-=$balance;
            $items[$index]['rescheduled_minor']=$balance;
            $items[$index]['installment_plan_id']=$schedule;
            $this->db->prepare('UPDATE student_fee_bills SET items=?,total_minor=total_minor-?,retained_fine_minor=? WHERE id=? AND student_id=?')
                ->execute([json_encode($items,JSON_THROW_ON_ERROR),$balance,$bill['effective_fine_minor'],$billId,$student]);
            if ($destination) {
                $targetItems=json_decode($destination['items'],true,32,JSON_THROW_ON_ERROR);
                $firstKey='installment:'.$schedule.':1';
                $targetItems[]=['key'=>$firstKey,'label'=>self::STRUCTURE_FEES[$component].' · installment 1/'.count($parts),
                    'amount_minor'=>$parts[0]['amount_minor']];
                $total=(int)$destination['total_minor']+$parts[0]['amount_minor'];
                if ($total>999999999) throw new HttpError(422,'The receiving bill would exceed the allowed total.');
                $this->db->prepare('UPDATE student_fee_bills SET items=?,total_minor=? WHERE id=?')
                    ->execute([json_encode($targetItems,JSON_THROW_ON_ERROR),$total,$destination['id']]);
                $this->db->prepare('INSERT INTO student_fee_claims(student_id,charge_key,bill_id) VALUES(?,?,?)')->execute([$student,$firstKey,$destination['id']]);
            }
            $this->writeAudit($actor,'student_fee_balance_rescheduled','student_fee_bill',(string)$billId,[
                'student_id'=>$student,'charge_key'=>$key,'schedule_id'=>$schedule,'transferred_minor'=>$balance,'destination_bill_id'=>$destination['id'] ?? null,'reason'=>$reason]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        Http::json(['success'=>true,'schedule_id'=>$schedule]);
    }
}
