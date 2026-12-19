<?php
declare(strict_types=1);

trait OperationsSchool
{
    private function operationYear(array $params,array $actor,bool $write=false): int
    {
        $year=$this->positiveId($params['academic_year_id']??($this->activeYear()['id']??null),'Academic year');
        $this->academicYearById($year);
        if ($write && $actor['role']!=='super_admin' && $year!==(int)($this->activeYear()['id']??0)) throw new HttpError(403,'Only Super Admin can change historical school operations.');
        return $year;
    }

    private function operationHistory(array $params): array
    {
        $year = $this->positiveId($params['academic_year_id'] ?? ($this->activeYear()['id'] ?? null), 'Academic year');
        $this->academicYearById($year);
        $class = isset($params['class_id']) ? $this->positiveId($params['class_id'], 'Class') : null;
        $section = isset($params['section_id']) ? $this->positiveId($params['section_id'], 'Section') : null;
        $outcomes = $this->approvedAnalyticsRows($year, $class, $section);
        foreach ($outcomes['numeric'] as &$row) {
            $maximum = $row['eligible_maximum'] ?? ((float)$row['formative_maximum'] + (float)$row['summative_maximum']);
            $earned = (float)$row['formative_marks'] + (float)$row['summative_marks'];
            $row['percentage'] = $row['effective_percentage'] !== null ? (float)$row['effective_percentage']
                : ($maximum > 0 ? 100 * $earned / $maximum : null);
            $row['grading_mode'] = 'marks';
        }
        unset($row);
        foreach ($outcomes['grades'] as &$row) {
            $row['percentage'] = null;
            $row['grading_mode'] = 'grade';
        }
        unset($row);
        return array_merge($outcomes['numeric'], $outcomes['grades']);
    }

    private function operationSupport(array $actor,string $method,array $parts): void
    {
        if($method==='GET') {
            $year=$this->operationYear($_GET,$actor);$params=[$year];$filter='';if($actor['role']==='teacher'){$filter=' AND n.assigned_to=?';$params[]=$actor['id'];}
            $q=$this->db->prepare('SELECT n.*,st.full_name,st.admission_number,u.display_name AS assigned_name FROM student_support_notes n JOIN students st ON st.id=n.student_id LEFT JOIN users u ON u.id=n.assigned_to WHERE n.academic_year_id=?'.$filter.' ORDER BY n.status,n.follow_up_on,n.id DESC');$q->execute($params);$notes=$q->fetchAll();
            $alerts=[];
            if($actor['role']!=='teacher') {
                $history=$this->operationHistory(['academic_year_id'=>$year]);$group=[];
                foreach($history as$r)if($r['assessment_type']==='checkpoint' && $r['percentage']!==null)$group[$r['student_id'].':'.$r['class_id'].':'.$r['subject_id']][]=$r;
                foreach($group as$rows) {
                    usort($rows,static fn($a,$b)=>((int)$a['assessment_order']<=>(int)$b['assessment_order'])?:strcmp($a['assessment_name'],$b['assessment_name']));
                    $last=end($rows);$reasons=[];$count=count($rows);$pass=true;foreach($this->gradingScale()as$band)if($last['percentage']>=(float)$band['minimum_percentage']){$pass=(bool)$band['is_passing'];break;}
                    if(!$pass)$reasons[]='Latest checkpoint is below the configured passing grade';
                    if($count>=2 && $last['percentage']-$rows[$count-2]['percentage']<=-10)$reasons[]='Dropped at least 10 percentage points since the previous checkpoint';
                    if($count>=3 && $rows[$count-3]['percentage']>$rows[$count-2]['percentage'] && $rows[$count-2]['percentage']>$last['percentage'])$reasons[]='Declined across three consecutive available checkpoints';
                    if($reasons)$alerts[]=['student_id'=>$last['student_id'],'full_name'=>$last['full_name'],'admission_number'=>$last['admission_number'],'subject'=>$last['subject_name'],'class_name'=>$last['class_name'],'reason'=>implode('; ',$reasons),'latest'=>round($last['percentage'],1)];
                }
                $q=$this->db->prepare('SELECT rr.student_id,rr.days_attended,aa.total_days,aa.section_id,aa.assessment_id,st.full_name,st.admission_number,a.name AS assessment_name FROM assessment_attendance_rows rr JOIN assessment_attendance aa ON aa.id=rr.attendance_id JOIN students st ON st.id=rr.student_id JOIN assessments a ON a.id=aa.assessment_id WHERE aa.academic_year_id=? AND NOT EXISTS(SELECT 1 FROM assessment_attendance later JOIN assessments la ON la.id=later.assessment_id WHERE later.academic_year_id=aa.academic_year_id AND later.section_id=aa.section_id AND la.stable_key=a.stable_key AND (later.updated_at>aa.updated_at OR(later.updated_at=aa.updated_at AND later.id>aa.id)))');$q->execute([$year]);
                foreach($q->fetchAll()as$r){$eligible=$this->exceptions->attendanceDays((int)$r['student_id'],(int)$r['section_id'],(int)$r['assessment_id'],$year);$total=$eligible??(int)$r['total_days'];if($total>0 && $r['days_attended']/$total<.75)$alerts[]=['student_id'=>$r['student_id'],'full_name'=>$r['full_name'],'admission_number'=>$r['admission_number'],'subject'=>'Attendance','reason'=>'Attendance below 75% for '.$r['assessment_name'],'latest'=>round($r['days_attended']/$total*100,1)];}
            }
            Http::json(['alerts'=>$alerts,'notes'=>$notes,'policy'=>'Review prompts only: below the configured pass grade, a 10-point drop, three declining available checkpoints, or attendance below 75%. Missing/exempt assessments are omitted.']);
        }
        $body=Http::body();$year=$this->operationYear($body,$actor,true);
        $status=$body['status']??'open';if(!in_array($status,['open','in_progress','resolved'],true))throw new HttpError(422,'Choose a valid support status.');
        $note=$this->nullableString($body['note']??null,2000);if(!$note)throw new HttpError(422,'Enter a support action or follow-up note.');
        $due=$this->nullableDate($body['follow_up_on']??null);
        if($method==='POST' && !isset($parts[2])) {
            Auth::requireRole('admin','super_admin');$student=$this->positiveId($body['student_id']??null,'Student');
            $q=$this->db->prepare('SELECT 1 FROM student_enrollments WHERE student_id=? AND academic_year_id=?');$q->execute([$student,$year]);if(!$q->fetchColumn())throw new HttpError(422,'Student is not enrolled in this year.');
            $assigned=empty($body['assigned_to'])?null:$this->positiveId($body['assigned_to'],'Assigned teacher');
            if($assigned!==null){$q=$this->db->prepare('SELECT 1 FROM users WHERE id=? AND role="teacher" AND is_active=1');$q->execute([$assigned]);if(!$q->fetchColumn())throw new HttpError(422,'Select an active teacher.');}
            $this->db->beginTransaction();try{$q=$this->db->prepare('INSERT INTO student_support_notes(academic_year_id,student_id,assigned_to,status,note,follow_up_on,created_by,created_at,updated_at)VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())');$q->execute([$year,$student,$assigned,$status,$note,$due,$actor['id']]);$id=(int)$this->db->lastInsertId();$this->writeAudit($actor,'student_support_opened','student_support',(string)$id,['student_id'=>$student,'assigned_to'=>$assigned,'note'=>$note]);$this->db->commit();Http::json(['id'=>$id],201);}catch(Throwable$e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
        }
        if($method==='PATCH' && isset($parts[2])) {
            $id=$this->positiveId($parts[2],'Support case');$q=$this->db->prepare('SELECT * FROM student_support_notes WHERE id=? AND academic_year_id=?');$q->execute([$id,$year]);$old=$q->fetch();if(!$old)throw new HttpError(404,'Support case was not found.');if($actor['role']==='teacher' && (int)$old['assigned_to']!==(int)$actor['id'])throw new HttpError(403,'This case is not assigned to you.');
            if(isset($body['student_id']) && (int)$body['student_id']!==(int)$old['student_id'])throw new HttpError(422,'Create a new support action instead of moving an existing student case.');
            $assigned=$old['assigned_to'];
            if($actor['role']!=='teacher' && array_key_exists('assigned_to',$body)){
                $assigned=empty($body['assigned_to'])?null:$this->positiveId($body['assigned_to'],'Assigned teacher');
                if($assigned!==null){$q=$this->db->prepare('SELECT 1 FROM users WHERE id=? AND role="teacher" AND is_active=1');$q->execute([$assigned]);if(!$q->fetchColumn())throw new HttpError(422,'Select an active teacher.');}
            }
            $this->db->beginTransaction();try{$q=$this->db->prepare('UPDATE student_support_notes SET status=?,note=?,follow_up_on=?,assigned_to=?,updated_at=UTC_TIMESTAMP() WHERE id=?');$q->execute([$status,$note,$due,$assigned,$id]);$this->writeAudit($actor,'student_support_updated','student_support',(string)$id,['before'=>$old,'status'=>$status,'note'=>$note,'follow_up_on'=>$due]);$this->db->commit();Http::json(['success'=>true]);}catch(Throwable$e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
        }
        throw new HttpError(405,'Support method is not supported.');
    }

    private function operationNoticeList(array $actor): array
    {
        $notices=[];
        if($actor['role']==='teacher') {
            $q=$this->db->prepare('SELECT rs.id,rs.assessment_id,rs.offering_id,rs.review_note,a.name,sub.name AS subject_name,(SELECT MAX(id) FROM result_approvals WHERE result_set_id=rs.id AND action="returned") AS event_id FROM result_sets rs JOIN assessments a ON a.id=rs.assessment_id JOIN subject_offerings so ON so.id=rs.offering_id JOIN subjects sub ON sub.id=so.subject_id JOIN academic_years y ON y.id=rs.academic_year_id WHERE rs.teacher_id=? AND rs.status="returned" AND y.status="active" AND '.$this->latestLogicalResultSql());$q->execute([$actor['id']]);
            foreach($this->availableAssessmentRows($q->fetchAll())as$r)$notices[]=['key'=>'returned:'.$r['id'].':'.($r['event_id']??0),'type'=>'Returned result','title'=>$r['subject_name'].' · '.$r['name'],'detail'=>$r['review_note']??'Correction required','href'=>'mark_entry.php'];
            $q=$this->db->prepare('SELECT a.id,a.name,a.stable_key,a.entry_deadline,so.id AS offering_id,sub.name AS subject_name FROM teacher_assignments ta JOIN subject_offerings so ON so.id=ta.offering_id JOIN subjects sub ON sub.id=so.subject_id JOIN sections s ON s.id=so.section_id JOIN exam_structure_versions v ON v.class_id=s.class_id AND v.academic_year_id=so.academic_year_id JOIN academic_years y ON y.id=v.academic_year_id AND y.status="active" JOIN assessments a ON a.structure_version_id=v.id WHERE ta.teacher_id=? AND ta.is_active=1 AND so.is_active=1 AND a.is_active=1 AND a.entry_deadline IS NOT NULL AND (a.mode="standalone" OR sub.grading_mode="grade" OR a.teacher_comments=1) AND a.entry_deadline<=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3 DAY) AND v.version_number=(SELECT MAX(x.version_number) FROM exam_structure_versions x WHERE x.class_id=v.class_id AND x.academic_year_id=v.academic_year_id) AND NOT EXISTS(SELECT 1 FROM result_sets rs JOIN assessments ra ON ra.id=rs.assessment_id WHERE rs.offering_id=so.id AND ra.stable_key=a.stable_key AND rs.status IN("submitted","approved"))');$q->execute([$actor['id']]);
            foreach($q->fetchAll()as$r)$notices[]=['key'=>'missing:'.$r['offering_id'].':'.$r['stable_key'].':'.str_replace(' ','T',$r['entry_deadline']).'Z','type'=>'Submission deadline','title'=>$r['subject_name'].' · '.$r['name'],'detail'=>'Due '.str_replace(' ','T',$r['entry_deadline']).'Z','href'=>'mark_entry.php'];
        } else {
            $rows=$this->db->query('SELECT rs.id,rs.assessment_id,rs.offering_id,rs.current_revision,a.name,sub.name AS subject_name FROM result_sets rs JOIN assessments a ON a.id=rs.assessment_id JOIN subject_offerings so ON so.id=rs.offering_id JOIN subjects sub ON sub.id=so.subject_id JOIN academic_years y ON y.id=rs.academic_year_id WHERE rs.status="submitted" AND y.status="active" AND '.$this->latestLogicalResultSql().' ORDER BY rs.submitted_at')->fetchAll();
            foreach($this->availableAssessmentRows($rows)as$r)$notices[]=['key'=>'review:'.$r['id'].':'.$r['current_revision'],'type'=>'Review required','title'=>$r['subject_name'].' · '.$r['name'],'detail'=>'A teacher submission needs review.','href'=>'admin-dashboard.php#result-review'];
            if($actor['role']==='super_admin')foreach($this->operationBackupAlerts()as$r)$notices[]=$r;
        }
        $q=$this->db->prepare('SELECT n.id,n.status,n.updated_at,n.note,n.follow_up_on,st.full_name FROM student_support_notes n JOIN students st ON st.id=n.student_id WHERE n.assigned_to=? AND n.status<>"resolved" ORDER BY n.follow_up_on,n.id');$q->execute([$actor['id']]);
        foreach($q->fetchAll()as$r)$notices[]=['key'=>'support:'.$r['id'].':'.substr(hash('sha256',json_encode($r,JSON_THROW_ON_ERROR)),0,16),'type'=>'Student follow-up','title'=>$r['full_name'],'detail'=>$r['note'].($r['follow_up_on']?' · follow up '.$r['follow_up_on']:''),'href'=>'staff-centre.php#support'];
        $q=$this->db->prepare('SELECT notice_key,read_at,acknowledged_at FROM staff_notice_receipts WHERE user_id=?');$q->execute([$actor['id']]);$receipts=[];foreach($q->fetchAll()as$r)$receipts[$r['notice_key']]=$r;
        foreach($notices as&$notice){$receipt=$receipts[$notice['key']]??[];$notice['read_at']=$receipt['read_at']??null;$notice['acknowledged_at']=$receipt['acknowledged_at']??null;}unset($notice);
        return $notices;
    }

    private function operationNotices(array $actor,string $method,array $parts): void
    {
        if ($method === 'GET') {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            Http::json(['notices'=>$this->operationNoticeList($actor)]);
        }
        if($method==='POST') {
            $body=Http::body();$keys=$body['keys']??[];$action=$body['action']??'read';if(!is_array($keys)||count($keys)>2000||!in_array($action,['read','acknowledge'],true))throw new HttpError(422,'Choose valid notices and an action.');
            $available=array_column($this->operationNoticeList($actor),'key');foreach($keys as$key)if(!is_string($key)||!in_array($key,$available,true))throw new HttpError(403,'A selected notice is not available to your account.');
            $this->db->beginTransaction();try{$q=$this->db->prepare('INSERT INTO staff_notice_receipts(user_id,notice_key,read_at,acknowledged_at) VALUES (?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE read_at=COALESCE(read_at,VALUES(read_at)),acknowledged_at=COALESCE(acknowledged_at,VALUES(acknowledged_at))');foreach($keys as$key)$q->execute([$actor['id'],$key,$action==='acknowledge'?gmdate('Y-m-d H:i:s'):null]);$this->db->commit();Http::json(['success'=>true]);}catch(Throwable$e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
        }
        throw new HttpError(405,'Notice method is not supported.');
    }

    private function operationBackupAlerts(): array
    {
        try{
            $state=(new DatabaseBackups($this->db))->noticeStatus();$daily=array_values(array_filter($state['backups'],static fn($b)=>$b['kind']==='Daily'&&$b['valid']&&($b['compatible']??true)));$alerts=[];
            if(empty($state['schedule']['unattended']))$alerts[]=['key'=>'backup:schedule','type'=>'Backup setup','title'=>'Automatic backup schedule is pending','detail'=>'Run the server backup installer as Windows Administrator.','href'=>'superadmin-backups.php'];
            if(!$daily || time()-strtotime($daily[0]['created_at'])>32*3600)$alerts[]=['key'=>'backup:overdue:'.date('Y-m-d'),'type'=>'Backup overdue','title'=>'No recent daily backup','detail'=>'The latest verified daily backup is missing or older than 32 hours.','href'=>'superadmin-backups.php'];
            if(!empty($state['job']['error']))$alerts[]=['key'=>'backup:failed:'.($state['job']['last_checked_at']??''),'type'=>'Backup failed','title'=>'Daily backup failed','detail'=>$state['job']['error'],'href'=>'superadmin-backups.php'];
            foreach($state['backups']as$b)if(!$b['valid'])$alerts[]=['key'=>'backup:corrupt:'.$b['id'],'type'=>'Backup integrity','title'=>'A retained backup failed verification','detail'=>$b['id'],'href'=>'superadmin-backups.php'];return$alerts;
        }catch(Throwable){return[['key'=>'backup:storage','type'=>'Backup storage','title'=>'Backup storage is unavailable','detail'=>'Check server storage permissions and free space.','href'=>'superadmin-backups.php']];}
    }

    private function operationHealth(): array
    {
        $q=$this->db->query('SELECT id,request_id,route,error_type,created_at FROM application_errors ORDER BY id DESC LIMIT 25');
        $queued=(int)$this->db->query('SELECT COUNT(*) FROM report_jobs WHERE status="queued"')->fetchColumn();
        $stalled=(int)$this->db->query('SELECT COUNT(*) FROM report_jobs WHERE status="running" AND heartbeat_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)')->fetchColumn();
        $free=@disk_free_space(DatabaseBackups::directory());
        return ['database'=>'Connected','storage_free_bytes'=>$free===false?null:$free,'storage_warning'=>$free!==false&&$free<1024*1024*1024,'extensions'=>['zip'=>extension_loaded('zip'),'pdo_mysql'=>extension_loaded('pdo_mysql'),'zlib'=>extension_loaded('zlib')],'backup_alerts'=>$this->operationBackupAlerts(),'queued_jobs'=>$queued,'stalled_jobs'=>$stalled,'recent_errors'=>$q->fetchAll(),'checked_at'=>gmdate('c')];
    }
}
