<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (($argv[1] ?? '') !== '--replace-known-demo-records') {
    fwrite(STDERR, "Use --replace-known-demo-records to replace explicitly identified fixtures.\n"); exit(2);
}
require dirname(__DIR__).'/app/bootstrap.php';
$db=Database::connection();
$quote=static fn(string $name): string => '`'.str_replace('`','``',$name).'`';
$db->beginTransaction();
try {
    $year=(int)$db->query("SELECT id FROM academic_years WHERE status='active' ORDER BY id DESC LIMIT 1 FOR UPDATE")->fetchColumn();
    if(!$year)throw new RuntimeException('An active academic year is required.');
    $sections=$db->query("SELECT sec.id,c.name FROM sections sec JOIN classes c ON c.id=sec.class_id WHERE sec.is_active=1 AND c.is_active=1 AND c.name IN ('I','II') ORDER BY c.sort_order,sec.name")->fetchAll();
    if(!$sections)throw new RuntimeException('No eligible Grade I or II sections.');
    $targets=$db->query("SELECT id FROM students WHERE notes='Fictional record for local testing.' OR notes='Fictional sample profile for portal testing.' OR (full_name='Student test' AND admission_number='BmSS-JS-22-2424') FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
    $foreignKeys=$db->query('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')->fetchAll();
    $byParent=[];
    foreach($foreignKeys as $key)$byParent[$key['REFERENCED_TABLE_NAME']][]=$key;
    $remove=function(string $table,string $column,array $values,array $trail=[])use(&$remove,$db,$byParent,$quote):void{
        if(!$values)return;
        if(in_array($table,$trail,true))throw new RuntimeException('Unexpected dependency cycle.');
        $where=$quote($column).' IN ('.implode(',',array_fill(0,count($values),'?')).')';
        foreach($byParent[$table] ?? [] as $key){
            $query=$db->prepare('SELECT DISTINCT '.$quote($key['REFERENCED_COLUMN_NAME']).' FROM '.$quote($table).' WHERE '.$where);
            $query->execute($values);
            $remove($key['TABLE_NAME'],$key['COLUMN_NAME'],$query->fetchAll(PDO::FETCH_COLUMN),[...$trail,$table]);
        }
        $db->prepare('DELETE FROM '.$quote($table).' WHERE '.$where)->execute($values);
    };
    $remove('students','id',$targets);
    $names=[['Ayaan','Malik','male'],['Maryam','Siddiqui','female'],['Hamza','Qureshi','male'],['Inaya','Ahmed','female'],['Zain','Raza','male'],['Hania','Khan','female'],['Ibrahim','Hassan','male'],['Alina','Mir','female'],['Rayyan','Iqbal','male'],['Zara','Ali','female'],['Abdullah','Farooq','male'],['Fatima','Sheikh','female'],['Mustafa','Tariq','male'],['Ayesha','Naeem','female'],['Yusuf','Aslam','male'],['Eshal','Akram','female'],['Ahmed','Javed','male'],['Hoorain','Saeed','female'],['Shahzain','Rehman','male'],['Maham','Butt','female'],['Saad','Chaudhry','male'],['Anaya','Hanif','female'],['Daniyal','Shah','male'],['Mishal','Khalid','female'],['Rayan','Younis','male'],['Areeba','Mansoor','female'],['Hassan','Rauf','male'],['Zoya','Waheed','female'],['Ali','Usman','male'],['Sana','Hameed','female']];
    $fathers=['Imran','Faisal','Omar','Bilal','Kamran','Salman'];$mothers=['Sadia','Nadia','Amina','Hina','Saira','Rabia'];
    $jobs=['Teacher','Civil engineer','Accountant','Shop owner','Software engineer','Administrator'];
    $insert=$db->prepare('INSERT INTO students(admission_number,full_name,phone,date_of_birth,gender,guardian_name,guardian_phone,father_status,mother_status,notes)VALUES(?,?,?,?,?,?,?,?,?,?)');
    $family=$db->prepare('INSERT INTO student_family_profiles(student_id,father_name,father_phone,father_occupation,father_email,mother_name,mother_phone,mother_occupation,mother_email,emergency_name_1,emergency_relationship_1,emergency_phone_1,home_address)VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $enroll=$db->prepare('INSERT INTO student_enrollments(student_id,academic_year_id,section_id,status,starts_on)VALUES(?,?,?,"active",?)');
    $history=$db->prepare('INSERT INTO student_admission_number_history(admission_number,student_id)VALUES(?,?)');
    foreach($names as $index=>[$first,$last,$gender]){
        $section=$sections[intdiv($index,6)%count($sections)];$slot=$index%6;
        $number='BES-26-'.str_pad((string)(101+$index),4,'0',STR_PAD_LEFT);
        $father=$fathers[$slot].' '.$last;$mother=$mothers[$slot].' '.$last;
        $phone='0300'.str_pad((string)(1000100+$index),7,'0',STR_PAD_LEFT);
        $motherPhone='0310'.str_pad((string)(1000100+$index),7,'0',STR_PAD_LEFT);
        $dob=sprintf('%d-%02d-%02d',$section['name']==='II'?2019:2020,1+$index%12,3+$index%24);
        $insert->execute([$number,$first.' '.$last,$phone,$dob,$gender,$father,$phone,'alive','alive','Fictional sample profile for portal testing.']);
        $id=(int)$db->lastInsertId();
        $family->execute([$id,$father,$phone,$jobs[$slot],strtolower($first).'.parent@example.com',$mother,$motherPhone,$slot%2?'Homemaker':'Teacher',strtolower($first).'.mother@example.com',$father,'Father',$phone,'House '.(12+$index).', Street '.(1+$index%8).', Westridge, Rawalpindi']);
        $enroll->execute([$id,$year,$section['id'],'2026-08-17']);$history->execute([$number,$id]);
    }
    $db->commit();echo 'Removed '.count($targets).' known test profiles and created '.count($names).' fictional student profiles.'.PHP_EOL;
} catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
