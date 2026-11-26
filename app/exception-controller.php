<?php
declare(strict_types=1);

trait ExceptionController
{
    private function sourceExcludedForRoster(int $target,int $offering,int $source,?int $revision=null): bool
    {
        if ($revision===null) {
            $q=$this->db->prepare('SELECT r.id FROM result_sets rs JOIN result_revisions r ON r.result_set_id=rs.id AND r.revision_number=rs.current_revision WHERE rs.assessment_id=? AND rs.offering_id=?');
            $q->execute([$target,$offering]); $saved=$q->fetchColumn(); $revision=$saved===false?null:(int)$saved;
        }
        if ($revision!==null) {
            $q=$this->db->prepare('SELECT student_id FROM student_result_rows WHERE revision_id=?'); $q->execute([$revision]);
        } else {
            $q=$this->db->prepare('SELECT e.student_id FROM student_enrollments e JOIN subject_offerings so ON so.section_id=e.section_id AND so.academic_year_id=e.academic_year_id WHERE so.id=? AND e.status="active"'); $q->execute([$offering]);
        }
        $students=$q->fetchAll(PDO::FETCH_COLUMN);
        if ($students===[]) return false;
        foreach ($students as $student) if (!$this->exceptions->find((int)$student,$offering,$target) && !$this->exceptions->find((int)$student,$offering,$source)) return false;
        return true;
    }
    private function exceptionalCalculation(int $target,int $offering,array $students,array $maxima,int $changed): array
    {
        $q=$this->db->prepare('SELECT src.*,ac.maximum_marks,rs.status,rs.current_revision,r.id AS revision_id
            FROM assessment_calculation_sources src JOIN assessment_components ac ON ac.assessment_id=src.source_assessment_id AND ac.component=src.component
            LEFT JOIN result_sets rs ON rs.assessment_id=src.source_assessment_id AND rs.offering_id=?
            LEFT JOIN result_revisions r ON r.result_set_id=rs.id AND r.revision_number=rs.current_revision
            WHERE src.target_assessment_id=? ORDER BY src.component,src.sort_order');
        $q->execute([$offering,$target]); $definitions=$q->fetchAll();
        $sources=[]; $inputs=[];
        foreach ($definitions as $definition) {
            $allExcluded=$students!==[];
            foreach ($students as $student) if (!$this->exceptions->find($student,$offering,$target) && !$this->exceptions->find($student,$offering,(int)$definition['source_assessment_id'])) { $allExcluded=false; break; }
            if ($allExcluded) { $sources[$definition['component']][]=['definition'=>$definition,'rows'=>[]]; continue; }
            if (!$definition['revision_id'] || ($definition['status']!=='approved' && !((int)$definition['source_assessment_id']===$changed && $definition['status']==='submitted'))) return ['ready'=>false];
            $rows=$this->db->prepare('SELECT * FROM student_result_rows WHERE revision_id=?'); $rows->execute([$definition['revision_id']]);
            $byStudent=[]; foreach ($rows->fetchAll() as $row) $byStudent[(int)$row['student_id']]=$row;
            $sources[$definition['component']][]=['definition'=>$definition,'rows'=>$byStudent];
            $inputs[]=['source_revision_id'=>(int)$definition['revision_id'],'source_assessment_id'=>(int)$definition['source_assessment_id'],'component'=>$definition['component'],'method'=>$definition['method'],'weight_percent'=>(float)$definition['weight_percent'],'source_maximum'=>(float)$definition['maximum_marks'],'target_maximum'=>$maxima[$definition['component']]];
        }
        $values=[]; $possible=[]; $excluded=[];
        foreach ($students as $student) {
            $case=$this->exceptions->find($student,$offering,$target);
            if ($case) { $excluded[$student]='exempt'; continue; }
            $legacyExcluded=false;
            foreach (['fa'=>'formative_marks','sa'=>'summative_marks'] as $component=>$field) {
                $values[$student][$component]=null; $possible[$student][$component]=0.0;
                if ($maxima[$component]<=0) continue;
                if (empty($sources[$component])) return ['ready'=>false];
                $score=0.0; $skipped=0.0; $weight=0.0; $available=false;
                foreach ($sources[$component] as $source) {
                    $d=$source['definition']; $row=$source['rows'][$student]??null;
                    if ($this->exceptions->find($student,$offering,(int)$d['source_assessment_id'])) { $skipped+=(float)$d['maximum_marks']; continue; }
                    if (!$row) return ['ready'=>false];
                    if ($row['exam_attendance']==='new_student') { $legacyExcluded=true; continue; }
                    if ($row['exam_attendance']==='exempt') { $skipped+=(float)$d['maximum_marks']; continue; }
                    $sourceMax=$row['eligible_'.$component.'_maximum']!==null?(float)$row['eligible_'.$component.'_maximum']:(float)$d['maximum_marks'];
                    if ($sourceMax<=0) { $skipped+=(float)$d['maximum_marks']; continue; }
                    if ($row[$field]===null) return ['ready'=>false];
                    $available=true;
                    if ($d['method']==='weighted') {
                        $w=(float)$d['weight_percent']*min(1,$sourceMax/(float)$d['maximum_marks']);
                        $score+=(float)$row[$field]/$sourceMax*$maxima[$component]*$w/100;
                        $weight+=$w;
                    } else { $score+=(float)$row[$field]; $skipped+=max(0,(float)$d['maximum_marks']-$sourceMax); }
                }
                $method=$sources[$component][0]['definition']['method'];
                $maximum=$available?($method==='weighted'?$maxima[$component]*$weight/100:max(0,$maxima[$component]-$skipped)):0;
                if ($score>$maximum+0.0001) throw new HttpError(409,'Calculated marks exceed this student eligible maximum. Correct the assessment structure.');
                $values[$student][$component]=$maximum>0?round($score,2):null;
                $possible[$student][$component]=round($maximum,4);
            }
            if ($legacyExcluded || array_sum($possible[$student])<=0) {
                $excluded[$student]=$legacyExcluded?'new_student':'exempt'; unset($values[$student]);
            }
        }
        return ['ready'=>true,'values'=>$values,'possible'=>$possible,'excluded'=>$excluded,'inputs'=>$inputs];
    }
    private function scoredExceptionRows(array $rows): array
    {
        return array_values(array_filter($this->exceptions->rows($rows),static fn(array $row):bool=>!in_array($row['exam_attendance']??'', ['exempt','new_student'],true)));
    }
    private function exceptionalCases(string $method, array $parts): void
    {
        $actor=Auth::requireRole('admin','super_admin');
        if ($method==='GET') {
            $yearId=isset($_GET['academic_year_id'])?$this->positiveId($_GET['academic_year_id'],'Academic year'):(int)($this->activeYear()['id']??0);
            $this->academicYearById($yearId);
            $q=$this->db->prepare('SELECT ec.*,st.full_name,st.admission_number,sub.name AS subject_name,c.name AS class_name,sec.name AS section_name,creator.display_name AS created_by_name,revoker.display_name AS revoked_by_name
                FROM student_exception_cases ec JOIN students st ON st.id=ec.student_id LEFT JOIN subjects sub ON sub.id=ec.subject_id LEFT JOIN classes c ON c.id=ec.class_id LEFT JOIN sections sec ON sec.id=ec.section_id
                LEFT JOIN users creator ON creator.id=ec.created_by LEFT JOIN users revoker ON revoker.id=ec.revoked_by WHERE ec.academic_year_id=? ORDER BY ec.id DESC');
            $q->execute([$yearId]);
            $students=$this->db->prepare('SELECT st.id,st.full_name,st.admission_number,e.section_id,sec.class_id,e.status,c.name AS class_name,sec.name AS section_name FROM students st JOIN student_enrollments e ON e.student_id=st.id JOIN sections sec ON sec.id=e.section_id JOIN classes c ON c.id=sec.class_id WHERE e.academic_year_id=? ORDER BY st.full_name');
            $students->execute([$yearId]);
            $assessments=$this->db->prepare('SELECT a.id,a.stable_key,a.name,a.type,v.class_id FROM assessments a JOIN exam_structure_versions v ON v.id=a.structure_version_id WHERE v.academic_year_id=? AND v.version_number=(SELECT MAX(latest.version_number) FROM exam_structure_versions latest WHERE latest.class_id=v.class_id AND latest.academic_year_id=v.academic_year_id) ORDER BY v.class_id,a.sort_order');
            $assessments->execute([$yearId]);
            $offerings=$this->db->prepare('SELECT so.id,so.section_id,so.subject_id,sub.name AS subject_name FROM subject_offerings so JOIN subjects sub ON sub.id=so.subject_id WHERE so.academic_year_id=? ORDER BY sub.name');
            $offerings->execute([$yearId]);
            Http::json(['cases'=>$q->fetchAll(),'students'=>$students->fetchAll(),'assessments'=>$assessments->fetchAll(),'offerings'=>$offerings->fetchAll(),
                'academic_years'=>$this->db->query('SELECT id,name,status FROM academic_years ORDER BY id DESC')->fetchAll(),'academic_year_id'=>$yearId,
                'can_write'=>$actor['role']==='super_admin'||$yearId===(int)($this->activeYear()['id']??0)]);
        }
        if ($method!=='POST') throw new HttpError(405,'Exceptional cases support GET and POST.');
        $body=Http::body();
        $this->validateImpactPreview($actor,'exception',$body);
        $reason=$this->nullableString($body['reason']??null,1000);
        if ($reason===null || mb_strlen($reason)<4) throw new HttpError(422,'Enter a meaningful reason of 4 to 1000 characters.');
        $this->db->beginTransaction();
        try {
            $revoking=isset($parts[1]) && ($parts[2]??'')==='revoke';
            if (isset($parts[1]) && !$revoking) throw new HttpError(404,'Exceptional case action was not found.');
            $existing=null;
            if ($revoking) {
                $id=$this->positiveId($parts[1],'Exceptional case');
                $q=$this->db->prepare('SELECT * FROM student_exception_cases WHERE id=?'); $q->execute([$id]); $existing=$q->fetch();
                if (!$existing) throw new HttpError(404,'Exceptional case was not found.');
                if ($existing['revoked_at']!==null) throw new HttpError(409,'This exceptional case has already been revoked.');
                $yearId=(int)$existing['academic_year_id']; $studentId=(int)$existing['student_id'];
            } else {
                $yearId=$this->positiveId($body['academic_year_id']??null,'Academic year');
                $studentId=$this->positiveId($body['student_id']??null,'Student');
            }
            $yearLock=$this->db->prepare('SELECT id,status FROM academic_years WHERE id=? FOR UPDATE'); $yearLock->execute([$yearId]); $year=$yearLock->fetch();
            if (!$year) throw new HttpError(404,'Academic year was not found.');
            if ($actor['role']==='admin' && $year['status']!=='active') throw new HttpError(403,'Only Super Admin can change historical exceptional cases.');
            $studentLock=$this->db->prepare('SELECT st.id,e.section_id,sec.class_id FROM students st JOIN student_enrollments e ON e.student_id=st.id JOIN sections sec ON sec.id=e.section_id WHERE st.id=? AND e.academic_year_id=? FOR UPDATE');
            $studentLock->execute([$studentId,$yearId]); $student=$studentLock->fetch();
            if (!$student) throw new HttpError(422,'The student must have an enrollment in this academic year.');
            if ($revoking) {
                $q=$this->db->prepare('SELECT * FROM student_exception_cases WHERE id=? FOR UPDATE'); $q->execute([$id]); $existing=$q->fetch();
                if ($existing['revoked_at']!==null) throw new HttpError(409,'This exceptional case has already been revoked.');
                $case=$existing;
                $this->db->prepare('UPDATE student_exception_cases SET revoked_at=UTC_TIMESTAMP(),revoked_by=?,revoke_reason=?,active_scope=NULL WHERE id=?')->execute([$actor['id'],$reason,$id]);
            } else {
                $type=$body['case_type']??'';
                if (!in_array($type,['subject_exemption','assessment_exclusion','attendance_adjustment'],true)) throw new HttpError(422,'Choose subject exemption, missed assessment or attendance adjustment.');
                $subjectId=($body['subject_id']??null)===null?null:$this->positiveId($body['subject_id'],'Subject');
                if ($type==='attendance_adjustment' && $subjectId!==null) throw new HttpError(422,'Attendance adjustments apply to the student, not a subject.');
                if ($type==='subject_exemption' && $subjectId===null) throw new HttpError(422,'Choose the subject this student does not study.');
                if ($subjectId!==null) {
                    $q=$this->db->prepare('SELECT 1 FROM subject_offerings WHERE academic_year_id=? AND section_id=? AND subject_id=?'); $q->execute([$yearId,$student['section_id'],$subjectId]);
                    if (!$q->fetchColumn()) throw new HttpError(422,'The selected subject is not offered to this student section in this year.');
                }
                $classId=null; $key=null; $eligibleDays=null; $sectionId=null;
                if (in_array($type,['assessment_exclusion','attendance_adjustment'],true)) {
                    $assessmentId=$this->positiveId($body['assessment_id']??null,'Assessment');
                    $assessment=$this->exceptions->assessment($assessmentId);
                    if (!$assessment || (int)$assessment['academic_year_id']!==$yearId || (int)$assessment['class_id']!==(int)$student['class_id']) throw new HttpError(422,'Choose an assessment in this student class and academic year.');
                    $key=$assessment['stable_key']; $classId=(int)$student['class_id'];
                }
                if ($type==='attendance_adjustment') {
                    $eligibleDays=filter_var($body['eligible_days']??null,FILTER_VALIDATE_INT);
                    if ($eligibleDays===false || $eligibleDays<0 || $eligibleDays>366) throw new HttpError(422,'Eligible school days must be a whole number from 0 to 366.');
                    $sectionId=(int)$student['section_id'];
                    $lock=$this->db->prepare('SELECT id FROM sections WHERE id=? FOR UPDATE'); $lock->execute([$sectionId]);
                    $headers=$this->db->prepare('SELECT aa.total_days,aar.days_attended FROM assessment_attendance aa JOIN assessments a ON a.id=aa.assessment_id LEFT JOIN assessment_attendance_rows aar ON aar.attendance_id=aa.id AND aar.student_id=? WHERE aa.academic_year_id=? AND aa.section_id=? AND a.stable_key=?');
                    $headers->execute([$studentId,$yearId,$sectionId,$key]);
                    foreach ($headers->fetchAll() as $header) {
                        if ($eligibleDays>(int)$header['total_days']) throw new HttpError(422,'Eligible school days cannot exceed the saved class total.');
                        if ($header['days_attended']!==null && (int)$header['days_attended']>$eligibleDays) throw new HttpError(409,'Saved days attended exceed the proposed eligible days. Have the HRT correct attendance first; saved attendance will not be reduced automatically.');
                    }
                }
                $scope=$type.':'.($subjectId??'*').':'.($classId??'*').':'.($key??'*');
                if ($type==='attendance_adjustment') $scope.=':section:'.$sectionId;
                $case=['academic_year_id'=>$yearId,'student_id'=>$studentId,'case_type'=>$type,'subject_id'=>$subjectId,'class_id'=>$classId,'section_id'=>$sectionId,'assessment_key'=>$key,'eligible_days'=>$eligibleDays];
                foreach ($this->exceptions->cases($yearId) as $other) {
                    if ((int)$other['student_id']!==$studentId) continue;
                    if ($other['case_type']===$type && $other['subject_id']===$subjectId && $other['assessment_key']===$key && $other['class_id']===$classId && ($type!=='attendance_adjustment' || (int)$other['section_id']===$sectionId)) throw new HttpError(409,'An active case already covers this selection.');
                }
                $q=$this->db->prepare('INSERT INTO student_exception_cases(academic_year_id,student_id,case_type,subject_id,class_id,section_id,assessment_key,eligible_days,reason,active_scope,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $q->execute([$yearId,$studentId,$type,$subjectId,$classId,$sectionId,$key,$eligibleDays,$reason,$scope,$actor['id']]); $id=(int)$this->db->lastInsertId();
            }
            $this->exceptions->clear();
            $attendanceOnly=$case['case_type']==='attendance_adjustment';
            $affected=$attendanceOnly?[]:$this->refreshExceptionResults($actor,$case,$revoking);
            $this->writeAudit($actor,$revoking?'student_exception_revoked':'student_exception_created','student_exception',(string)$id,['before'=>$existing,'case'=>$case,'reason'=>$reason,'review_required_results'=>$affected]);
            $this->db->commit();
            Http::json(['id'=>$id,'review_required_results'=>$affected,'message'=>$attendanceOnly?($revoking?'Attendance exception revoked. Reports now use the class school-day total.':'Attendance exception saved. Attendance entry and reports now use this student eligible school days.'):'Saved. Affected saved results require administrator review before publication.'],$revoking?200:201);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof PDOException && (string)$error->getCode()==='23000') throw new HttpError(409,'An active case already covers this student and selection.');
            throw $error;
        }
    }

    private function refreshExceptionResults(array $actor,array $case,bool $revoking): array
    {
        $q=$this->db->prepare('SELECT DISTINCT rs.id,rs.offering_id,rs.assessment_id,rs.status,rs.current_revision,a.mode,sub.grading_mode
            FROM result_sets rs JOIN subject_offerings so ON so.id=rs.offering_id JOIN subjects sub ON sub.id=so.subject_id
            JOIN assessments a ON a.id=rs.assessment_id JOIN exam_structure_versions v ON v.id=a.structure_version_id
            WHERE rs.academic_year_id=? AND (? IS NULL OR so.subject_id=?) AND (? IS NULL OR (v.class_id=? AND a.stable_key=?))
            AND (EXISTS(SELECT 1 FROM student_enrollments e WHERE e.student_id=? AND e.academic_year_id=rs.academic_year_id AND e.section_id=so.section_id)
              OR EXISTS(SELECT 1 FROM student_result_rows rr JOIN result_revisions r ON r.id=rr.revision_id WHERE r.result_set_id=rs.id AND rr.student_id=?)) ORDER BY rs.offering_id,rs.id');
        $q->execute([$case['academic_year_id'],$case['subject_id'],$case['subject_id'],$case['assessment_key'],$case['class_id'],$case['assessment_key'],$case['student_id'],$case['student_id']]);
        $affected=[]; $sources=[];
        foreach ($q->fetchAll() as $result) {
            $lock=$this->db->prepare('SELECT id FROM subject_offerings WHERE id=? FOR UPDATE'); $lock->execute([$result['offering_id']]);
            $fresh=$this->db->prepare('SELECT status,current_revision FROM result_sets WHERE id=? FOR UPDATE'); $fresh->execute([$result['id']]); $result=array_replace($result,$fresh->fetch());
            if ((int)$result['current_revision']<1) continue;
            $row=$this->db->prepare('SELECT exam_attendance FROM student_result_rows WHERE revision_id=? AND student_id=?');
            $row->execute([$this->currentRevisionId((int)$result['id'],(int)$result['current_revision']),$case['student_id']]);
            $saved=$row->fetchColumn();
            if ($saved!==false && in_array($result['status'],['approved','submitted'],true)) {
                $oldRevision=$this->currentRevisionId((int)$result['id'],(int)$result['current_revision']);
                $copy=$this->db->prepare('INSERT INTO result_revisions(result_set_id,revision_number,structure_version_id,changed_by,source,change_note,is_submitted) SELECT result_set_id,revision_number+1,structure_version_id,?,?,"Student exceptional case changed; review eligibility.",0 FROM result_revisions WHERE id=?');
                $copy->execute([$actor['id'],$actor['role'],$oldRevision]); $newRevision=(int)$this->db->lastInsertId();
                $this->db->prepare('INSERT INTO student_result_rows(revision_id,student_id,formative_marks,summative_marks,exam_attendance,grade,effective_percentage,eligible_maximum,eligible_fa_maximum,eligible_sa_maximum,award_note,teacher_comment) SELECT ?,student_id,formative_marks,summative_marks,exam_attendance,grade,effective_percentage,eligible_maximum,eligible_fa_maximum,eligible_sa_maximum,award_note,teacher_comment FROM student_result_rows WHERE revision_id=?')->execute([$newRevision,$oldRevision]);
                $this->db->prepare('INSERT INTO result_calculation_inputs(result_revision_id,source_revision_id,source_assessment_id,component,method,weight_percent,source_maximum,target_maximum) SELECT ?,source_revision_id,source_assessment_id,component,method,weight_percent,source_maximum,target_maximum FROM result_calculation_inputs WHERE result_revision_id=?')->execute([$newRevision,$oldRevision]);
                $this->db->prepare('INSERT INTO result_overall_blend_inputs(result_revision_id,source_revision_id,source_assessment_id,weight_percent) SELECT ?,source_revision_id,source_assessment_id,weight_percent FROM result_overall_blend_inputs WHERE result_revision_id=?')->execute([$newRevision,$oldRevision]);
                $status=$revoking && $saved==='exempt'?'returned':'submitted';
                $this->db->prepare('UPDATE result_sets SET current_revision=current_revision+1,status=?,approved_at=NULL,approved_by=NULL,review_note=? WHERE id=?')->execute([$status,'Student exceptional case changed. Review eligibility and results.',$result['id']]);
                if ($status==='returned') {
                    $this->writeApproval((int)$result['id'],$newRevision,$actor,'returned','Exceptional case revoked; eligible marks need correction.');
                    $owner=$this->db->prepare('SELECT teacher_id FROM teacher_assignments WHERE offering_id=? AND is_active=1');$owner->execute([$result['offering_id']]);$assignee=$owner->fetchColumn();
                    if($assignee!==false)$this->handoverEditableResults($actor,(int)$result['offering_id'],(int)$assignee);
                }
                $affected[]=(int)$result['id'];
            }
            $this->syncAttendanceCases((int)$result['id'],$this->currentRevisionId((int)$result['id'],$this->currentRevisionNumber((int)$result['id'])),[]);
            $sources[$result['offering_id'].':'.$result['assessment_id']]=[(int)$result['assessment_id'],(int)$result['offering_id']];
        }
        // A genuinely missed checkpoint may have no result set at all.
        $missing=$this->db->prepare('SELECT a.id AS assessment_id,so.id AS offering_id FROM subject_offerings so JOIN student_enrollments e ON e.section_id=so.section_id AND e.academic_year_id=so.academic_year_id JOIN sections sec ON sec.id=so.section_id JOIN exam_structure_versions v ON v.class_id=sec.class_id AND v.academic_year_id=so.academic_year_id JOIN assessments a ON a.structure_version_id=v.id WHERE e.student_id=? AND so.academic_year_id=? AND (? IS NULL OR so.subject_id=?) AND (? IS NULL OR (v.class_id=? AND a.stable_key=?)) AND NOT EXISTS(SELECT 1 FROM result_sets rs WHERE rs.offering_id=so.id AND rs.assessment_id=a.id) ORDER BY so.id,a.id');
        $missing->execute([$case['student_id'],$case['academic_year_id'],$case['subject_id'],$case['subject_id'],$case['assessment_key'],$case['class_id'],$case['assessment_key']]);
        foreach ($missing->fetchAll() as $pair) {
            $lock=$this->db->prepare('SELECT id FROM subject_offerings WHERE id=? FOR UPDATE'); $lock->execute([$pair['offering_id']]);
            $sources[$pair['offering_id'].':'.$pair['assessment_id']]=[(int)$pair['assessment_id'],(int)$pair['offering_id']];
        }
        foreach ($sources as [$assessment,$offering]) $this->recalculateDependentResults($actor,$assessment,$offering);
        return $affected;
    }
}
