<?php
declare(strict_types=1);
trait OperationsTools
{
    private function operationExam(int $id): array
    {
        $q=$this->db->prepare('SELECT * FROM assessments WHERE id=?');$q->execute([$id]);$row=$q->fetch();if(!$row)throw new HttpError(404,'Assessment was not found.');return$row;
    }
    private function operationImpactScope(string $type,array $body): array
    {
        $where='1=1';$values=[];
        $year=$body['academic_year_id']??($this->activeYear()['id']??0);
        if($year){$where.=' AND rs.academic_year_id=?';$values[]=$this->positiveId($year,'Academic year');}
        if(!empty($body['class_id'])){$where.=' AND v.class_id=?';$values[]=$this->positiveId($body['class_id'],'Class');}
        if(!empty($body['subject_id'])){$where.=' AND so.subject_id=?';$values[]=$this->positiveId($body['subject_id'],'Subject');}
        if($type==='exception' && !empty($body['student_id'])){$where.=' AND EXISTS(SELECT 1 FROM student_result_rows rr JOIN result_revisions revision ON revision.id=rr.revision_id WHERE revision.result_set_id=rs.id AND rr.student_id=?)';$values[]=$this->positiveId($body['student_id'],'Student');}
        $q=$this->db->prepare('SELECT rs.id,rs.current_revision,rs.status,rs.updated_at,so.section_id,v.class_id,a.name,a.stable_key,sub.name AS subject_name,(SELECT COUNT(*) FROM student_result_rows rr JOIN result_revisions r ON r.id=rr.revision_id WHERE r.result_set_id=rs.id AND r.revision_number=rs.current_revision) AS students FROM result_sets rs JOIN assessments a ON a.id=rs.assessment_id JOIN exam_structure_versions v ON v.id=a.structure_version_id JOIN subject_offerings so ON so.id=rs.offering_id JOIN subjects sub ON sub.id=so.subject_id WHERE '.$where.' ORDER BY rs.id');$q->execute($values);$results=$q->fetchAll();
        $q=$this->db->prepare('SELECT id,full_name,admission_number,updated_at FROM students WHERE id IN(SELECT student_id FROM student_enrollments WHERE academic_year_id=?) ORDER BY id');$q->execute([(int)$year]);$students=$q->fetchAll();
        $source=[$results,$students,$this->gradingScale(),$this->assessmentAvailability()];
        return ['results'=>$results,'publications'=>[],'student_count'=>count($students),'source_hash'=>hash('sha256',json_encode($source,JSON_THROW_ON_ERROR)),
            'explanation'=>$type==='grading'?'Newly saved marks use the proposed scale; previously saved grades keep their recorded grade.':($type==='structure'?'Assessment changes can carry forward drafts, disable removed assessments and require calculated results to be regenerated.':'Eligibility changes can reopen affected approvals and change report denominators or attendance totals.')];
    }

    private function operationPreview(array $actor,string $type,array $payload,string $hash): string
    {
        $token=bin2hex(random_bytes(24));$q=$this->db->prepare('INSERT INTO operations_previews(token,actor_id,preview_type,payload,source_hash,expires_at,created_at)VALUES(?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 15 MINUTE),UTC_TIMESTAMP())');$q->execute([$token,$actor['id'],$type,json_encode($payload,JSON_THROW_ON_ERROR),$hash]);return$token;
    }

    private function operationPreviewRow(array $actor,string $token,string $type): array
    {
        if(!preg_match('/^[a-f0-9]{48}$/',$token))throw new HttpError(422,'A valid preview token is required.');
        $q=$this->db->prepare('SELECT * FROM operations_previews WHERE token=? AND actor_id=? AND preview_type=? AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP()');$q->execute([$token,$actor['id'],$type]);$row=$q->fetch();
        if(!$row)throw new HttpError(409,'This preview expired or was already used. Review the changes again.');
        $row['data']=json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR);return$row;
    }

    private function validateImpactPreview(array $actor,string $type,array $body): void
    {
        if(empty($body['impact_token']))return; // Older API clients retain their existing validated workflows.
        $token=$body['impact_token'];unset($body['impact_token']);
        $preview=$this->operationPreviewRow($actor,$token,'impact:'.$type);
        if($preview['data']!=$body)throw new HttpError(409,'The proposed changes differ from the reviewed preview. Review them again.');
        $scope=$this->operationImpactScope($type,$body);
        if(!hash_equals($preview['source_hash'],$scope['source_hash']))throw new HttpError(409,'Affected school data changed after the preview. Review it again.');
    }

    private function operationImpact(array $actor,string $method): void
    {
        Http::requireMethod('POST');$body=Http::body();$type=$body['change_type']??'';$proposal=$body['proposal']??null;
        if(!in_array($type,['grading','structure','exception','catalog'],true)||!is_array($proposal))throw new HttpError(422,'Choose a supported change and its proposed values.');
        if(in_array($type,['grading','structure','catalog'],true))Auth::requireRole('super_admin');
        $scope=$this->operationImpactScope($type,$proposal);$token=$this->operationPreview($actor,'impact:'.$type,$proposal,$scope['source_hash']);Http::json($scope+['token'=>$token]);
    }

    private function operationImportValidate(array $actor,array $body): array
    {
        $type=$body['type']??'';$rows=$body['rows']??[];if(!in_array($type,['students','marks'],true)||!is_array($rows)||!$rows||count($rows)>1000)throw new HttpError(422,'Choose student or marks import with 1 to 1000 rows.');
        $errors=[];$normalized=[];$seen=[];$year=$this->activeYear(true);$source=[];
        if(!empty($body['academic_year_id'])&&(int)$body['academic_year_id']!==(int)$year['id'])throw new HttpError(403,'Imports are available only for the active academic year.');
        if($type==='students'){
            foreach($rows as$i=>$row){
                if(!is_array($row)){$errors[]=['row'=>$i+2,'error'=>'Row is invalid'];continue;}
                $name=trim((string)($row['full_name']??''));$admission=trim((string)($row['admission_number']??''));$class=trim((string)($row['class_name']??''));$section=trim((string)($row['section_name']??''));$phone=trim((string)($row['phone']??''));
                if(!$name||mb_strlen($name)>180||!$admission||mb_strlen($admission)>80||mb_strlen($phone)>40){$errors[]=['row'=>$i+2,'error'=>'Name, admission number or phone is missing/too long'];continue;}
                $key=mb_strtolower($admission);if(isset($seen[$key]))$errors[]=['row'=>$i+2,'error'=>'Duplicate admission number in this file'];$seen[$key]=true;
                $q=$this->db->prepare('SELECT student_id FROM student_admission_number_history WHERE admission_number=?');$q->execute([$admission]);$existing=$q->fetchColumn();if($existing!==false)$errors[]=['row'=>$i+2,'error'=>'Admission number is already reserved'];
                $q=$this->db->prepare('SELECT sec.id FROM sections sec JOIN classes c ON c.id=sec.class_id WHERE LOWER(c.name)=LOWER(?) AND LOWER(sec.name)=LOWER(?) AND c.is_active=1 AND sec.is_active=1');$q->execute([$class,$section]);$sectionId=$q->fetchColumn();if(!$sectionId)$errors[]=['row'=>$i+2,'error'=>'Active class/section was not found'];
                $normalized[]=['full_name'=>$name,'admission_number'=>$admission,'class_name'=>$class,'section_name'=>$section,'phone'=>$phone];$source[]=[$admission,$existing,$sectionId];
            }
        }else{
            $offering=$this->positiveId($body['offering_id']??null,'Offering');$assessment=$this->positiveId($body['assessment_id']??null,'Assessment');
            $q=$this->db->prepare('SELECT so.*,s.class_id,sub.grading_mode FROM subject_offerings so JOIN sections s ON s.id=so.section_id JOIN subjects sub ON sub.id=so.subject_id WHERE so.id=?');$q->execute([$offering]);$scope=$q->fetch();if(!$scope)throw new HttpError(422,'Offering was not found.');
            if((int)$scope['academic_year_id']!==(int)$year['id'])throw new HttpError(403,'Marks imports are available only for the active year.');
            $this->requireAssessmentForSection($assessment,(int)$scope['section_id'],(int)$year['id']);$exam=$this->operationExam($assessment);$max=$this->componentMaxima($assessment);
            if($scope['grading_mode']==='marks' && $exam['mode']!=='standalone')throw new HttpError(422,'Calculated numeric assessments cannot accept imported marks.');
            $q=$this->db->prepare('SELECT st.id,st.admission_number,st.full_name FROM student_enrollments e JOIN students st ON st.id=e.student_id WHERE e.academic_year_id=? AND e.section_id=? AND e.status="active"');$q->execute([$year['id'],$scope['section_id']]);$roster=$q->fetchAll();$byAdmission=[];foreach($roster as$r)$byAdmission[mb_strtolower($r['admission_number'])]=(int)$r['id'];
            $options=[];if($scope['grading_mode']==='grade'){$q=$this->db->prepare('SELECT grade_value FROM subject_grade_options WHERE subject_id=? ORDER BY sort_order');$q->execute([$scope['subject_id']]);$options=$q->fetchAll(PDO::FETCH_COLUMN);}
            foreach($rows as$i=>$row){
                $key=mb_strtolower(trim((string)($row['admission_number']??'')));$student=$byAdmission[$key]??null;
                if(!$student){$errors[]=['row'=>$i+2,'error'=>'Student is not in the active roster'];continue;}
                if(isset($seen[$student]))$errors[]=['row'=>$i+2,'error'=>'Duplicate student row'];$seen[$student]=true;
                if($this->exceptions->find($student,$offering,$assessment)){$errors[]=['row'=>$i+2,'error'=>'Student is excluded from this subject/assessment'];continue;}
                $record=['student_id'=>$student,'admission_number'=>$row['admission_number'],'attendance'=>'present','teacher_comment'=>trim((string)($row['teacher_comment']??''))];
                if($scope['grading_mode']==='grade'){$grade=trim((string)($row['grade']??''));if(!in_array($grade,$options,true))$errors[]=['row'=>$i+2,'error'=>'Grade is not an allowed option'];$record['grade']=$grade;}
                else foreach(['formative'=>'fa','summative'=>'sa']as$field=>$component){$value=$row[$field]??'';if($max[$component]<=0){$record[$field]=null;continue;}$number=filter_var($value,FILTER_VALIDATE_FLOAT);if($number===false||!is_finite((float)$number)||$number<0||$number>$max[$component])$errors[]=['row'=>$i+2,'error'=>ucfirst($field).' must be between 0 and '.$max[$component]];$record[$field]=$number;}
                if(mb_strlen($record['teacher_comment'])>1000)$errors[]=['row'=>$i+2,'error'=>'Comment exceeds 1000 characters'];if(!array_key_exists('teacher_comment',$row))unset($record['teacher_comment']);$normalized[]=$record;
            }
            foreach($roster as$r)if(!isset($seen[(int)$r['id']])&&!$this->exceptions->find((int)$r['id'],$offering,$assessment))$errors[]=['row'=>0,'error'=>'Missing required student '.$r['admission_number']];
            $q=$this->db->prepare('SELECT * FROM result_sets WHERE offering_id=? AND assessment_id=?');$q->execute([$offering,$assessment]);$result=$q->fetch()?:null;
            if($result && !in_array($result['status'],['draft','returned'],true))$errors[]=['row'=>0,'error'=>'Only draft or returned results can accept an import'];
            if($result && (int)$result['current_revision']>0){$q=$this->db->prepare('SELECT COUNT(*) FROM student_result_rows rr JOIN result_revisions r ON r.id=rr.revision_id WHERE r.result_set_id=? AND r.revision_number=? AND rr.exam_attendance NOT IN("present","exempt")');$q->execute([$result['id'],$result['current_revision']]);if((int)$q->fetchColumn()>0)$errors[]=['row'=>0,'error'=>'Existing exam attendance cases or awards require manual correction in Marks Entry.'];}
            $source=[$scope,$exam,$roster,$result,$this->gradingScale(),$this->exceptions->cases((int)$year['id'])];
            $body['expected_revision']=$result['current_revision']??0;
        }
        if($type==='students')$body['rows']=$normalized;
        else $body['records']=$normalized;
        return ['valid'=>$errors===[],'errors'=>$errors,'rows'=>$normalized,'payload'=>$body,'source_hash'=>hash('sha256',json_encode([$year,$source],JSON_THROW_ON_ERROR))];
    }

    private function operationImports(array $actor,string $method,array $parts): void
    {
        Http::requireMethod('POST');$body=Http::body();
        if(($parts[2]??'')==='preview'){
            $result=$this->operationImportValidate($actor,$body);$token=$result['valid']?$this->operationPreview($actor,'import',$result['payload'],$result['source_hash']):null;unset($result['payload']);Http::json($result+['token'=>$token]);
        }
        if(($parts[2]??'')==='commit'){
            $preview=$this->operationPreviewRow($actor,(string)($body['token']??''),'import');$check=$this->operationImportValidate($actor,$preview['data']);
            if(!$check['valid']||!hash_equals($preview['source_hash'],$check['source_hash']))throw new HttpError(409,'School data changed after the import preview. Preview the file again.');
            // Claim once; all actual inserts/mark updates still use the existing atomic workflows.
            $q=$this->db->prepare('UPDATE operations_previews SET consumed_at=UTC_TIMESTAMP() WHERE token=? AND consumed_at IS NULL');$q->execute([$preview['token']]);if(!$q->rowCount())throw new HttpError(409,'This import was already committed.');
            if($preview['data']['type']==='students')$this->bulkCreateStudents($actor,['rows'=>$preview['data']['rows']]);
            $this->operationCommitMarks($actor,$preview['data']);
        }
        throw new HttpError(404,'Import endpoint was not found.');
    }

    private function operationCommitMarks(array $actor,array $body): void
    {
        // Admin imports use the established administrator edit/review pipeline.
        // New drafts are owned by the active assigned teacher, never by the importer.
        $offering=(int)$body['offering_id'];$assessment=(int)$body['assessment_id'];
        $q=$this->db->prepare('SELECT teacher_id FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id WHERE ta.offering_id=? AND ta.is_active=1 AND u.is_active=1 AND u.role="teacher"');$q->execute([$offering]);$teacher=$q->fetchColumn();if(!$teacher)throw new HttpError(409,'Assign an active teacher before importing marks.');
        $this->db->beginTransaction();try{
            $lock=$this->db->prepare('SELECT id FROM subject_offerings WHERE id=? FOR UPDATE');$lock->execute([$offering]);
            $q=$this->db->prepare('SELECT * FROM result_sets WHERE offering_id=? AND assessment_id=? FOR UPDATE');$q->execute([$offering,$assessment]);$result=$q->fetch();
            if(($result['current_revision']??0)!=$body['expected_revision'] || ($result&&!in_array($result['status'],['draft','returned'],true)))throw new HttpError(409,'The result changed. Preview the import again.');
            $scope=$this->operationExam($assessment);$q=$this->db->prepare('SELECT academic_year_id FROM subject_offerings WHERE id=?');$q->execute([$offering]);$year=(int)$q->fetchColumn();
            if(!$result){$q=$this->db->prepare('INSERT INTO result_sets(academic_year_id,offering_id,assessment_id,teacher_id)VALUES(?,?,?,?)');$q->execute([$year,$offering,$assessment,$teacher]);$id=(int)$this->db->lastInsertId();$q=$this->db->prepare('SELECT * FROM result_sets WHERE id=?');$q->execute([$id]);$result=$q->fetch();}
            $records=$body['records'];
            $comments=[];if((int)$result['current_revision']>0){$q=$this->db->prepare('SELECT rr.student_id,rr.teacher_comment FROM student_result_rows rr JOIN result_revisions r ON r.id=rr.revision_id WHERE r.result_set_id=? AND r.revision_number=?');$q->execute([$result['id'],$result['current_revision']]);$comments=$q->fetchAll(PDO::FETCH_KEY_PAIR);}
            foreach($records as&$record)if(!array_key_exists('teacher_comment',$record))$record['teacher_comment']=$comments[$record['student_id']]??null;unset($record);
            $q=$this->db->prepare('SELECT e.student_id FROM student_enrollments e JOIN subject_offerings so ON so.section_id=e.section_id AND so.academic_year_id=e.academic_year_id WHERE so.id=? AND e.status="active"');$q->execute([$offering]);
            foreach($q->fetchAll(PDO::FETCH_COLUMN)as$id)if($this->exceptions->find((int)$id,$offering,$assessment))$records[]=['student_id'=>(int)$id,'attendance'=>'exempt'];
            $revision=$this->writeRevision($result,$scope,$actor,$records,$actor['role'],'Reviewed marks import',false,true,[],true);
            $this->db->prepare('UPDATE result_sets SET current_revision=current_revision+1 WHERE id=?')->execute([$result['id']]);
            $this->syncAttendanceCases((int)$result['id'],$revision,$records);
            $this->writeAudit($actor,'marks_imported','result_set',(string)$result['id'],['rows'=>count($records),'previewed'=>true]);$this->db->commit();Http::json(['result_id'=>(int)$result['id'],'message'=>'Imported into the teacher draft. Normal submission and administrator approval are still required.']);
        }catch(Throwable$e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
    }
}
