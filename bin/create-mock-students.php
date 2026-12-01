<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $db = Database::connection();
    
    // Get active academic year
    $yearStmt = $db->query("SELECT id FROM academic_years WHERE status = 'active' ORDER BY id DESC LIMIT 1");
    $year = $yearStmt->fetch();
    if (!$year) {
        fwrite(STDERR, "No active academic year found.\n");
        exit(1);
    }
    $yearId = (int)$year['id'];
    echo "Using academic year: {$year['id']}\n";
    
    // Get sections with their class info
    $sectionsStmt = $db->query("
        SELECT s.id, s.name as section_name, s.class_id, c.name as class_name, c.sort_order
        FROM sections s
        JOIN classes c ON c.id = s.class_id
        WHERE s.is_active = 1 AND c.is_active = 1
        ORDER BY c.sort_order, s.name
    ");
    $sections = $sectionsStmt->fetchAll();
    
    if (empty($sections)) {
        fwrite(STDERR, "No active sections found.\n");
        exit(1);
    }
    echo "Found " . count($sections) . " sections\n";
    
    // Realistic Pakistani student data
    $students = [
        // Class I (Primary) - ~6-7 years old (born 2019-2020)
        ['class' => 'I', 'section' => 'Earth', 'gender' => 'Male', 'admission' => 'ADM-2026-001', 'name' => 'Muhammad Ahmad Khan', 'dob' => '2019-03-15', 'father' => 'Khalid Khan', 'mother' => 'Ayesha Khan', 'father_phone' => '0300-1234567', 'mother_phone' => '0301-1234567', 'father_occ' => 'Software Engineer', 'mother_occ' => 'Teacher', 'guardian' => 'Khalid Khan', 'guardian_phone' => '0300-1234567'],
        ['class' => 'I', 'section' => 'Earth', 'gender' => 'Female', 'admission' => 'ADM-2026-002', 'name' => 'Fatima Zahra', 'dob' => '2019-07-22', 'father' => 'Imran Ali', 'mother' => 'Sana Imran', 'father_phone' => '0321-2345678', 'mother_phone' => '0322-2345678', 'father_occ' => 'Doctor', 'mother_occ' => 'Homemaker', 'guardian' => 'Imran Ali', 'guardian_phone' => '0321-2345678'],
        ['class' => 'I', 'section' => 'Earth', 'gender' => 'Male', 'admission' => 'ADM-2026-003', 'name' => 'Abdullah Hassan', 'dob' => '2019-11-05', 'father' => 'Hassan Raza', 'mother' => 'Zara Hassan', 'father_phone' => '0333-3456789', 'mother_phone' => '0334-3456789', 'father_occ' => 'Business Owner', 'mother_occ' => 'Bank Officer', 'guardian' => 'Hassan Raza', 'guardian_phone' => '0333-3456789'],
        ['class' => 'I', 'section' => 'Earth', 'gender' => 'Female', 'admission' => 'ADM-2026-004', 'name' => 'Ayesha Noor', 'dob' => '2020-01-18', 'father' => 'Noor Ahmed', 'mother' => 'Hina Noor', 'father_phone' => '0345-4567890', 'mother_phone' => '0346-4567890', 'father_occ' => 'Civil Engineer', 'mother_occ' => 'Nurse', 'guardian' => 'Noor Ahmed', 'guardian_phone' => '0345-4567890'],
        ['class' => 'I', 'section' => 'Earth', 'gender' => 'Male', 'admission' => 'ADM-2026-005', 'name' => 'Usman Ghani', 'dob' => '2019-09-30', 'father' => 'Ghani Ullah', 'mother' => 'Rukhsana Ghani', 'father_phone' => '0312-5678901', 'mother_phone' => '0313-5678901', 'father_occ' => 'Accountant', 'mother_occ' => 'Homemaker', 'guardian' => 'Ghani Ullah', 'guardian_phone' => '0312-5678901'],
        
        ['class' => 'I', 'section' => 'Saturn', 'gender' => 'Female', 'admission' => 'ADM-2026-006', 'name' => 'Zainab Bibi', 'dob' => '2019-05-12', 'father' => 'Muhammad Rafiq', 'mother' => 'Shabana Rafiq', 'father_phone' => '0302-6789012', 'mother_phone' => '0303-6789012', 'father_occ' => 'Police Officer', 'mother_occ' => 'Teacher', 'guardian' => 'Muhammad Rafiq', 'guardian_phone' => '0302-6789012'],
        ['class' => 'I', 'section' => 'Saturn', 'gender' => 'Male', 'admission' => 'ADM-2026-007', 'name' => 'Hamza Ali', 'dob' => '2020-03-08', 'father' => 'Ali Raza', 'mother' => 'Nadia Ali', 'father_phone' => '0323-7890123', 'mother_phone' => '0324-7890123', 'father_occ' => 'Electrician', 'mother_occ' => 'Seamstress', 'guardian' => 'Ali Raza', 'guardian_phone' => '0323-7890123'],
        ['class' => 'I', 'section' => 'Saturn', 'gender' => 'Female', 'admission' => 'ADM-2026-008', 'name' => 'Maryam Fatima', 'dob' => '2019-12-25', 'father' => 'Fatima Hussain', 'mother' => 'Saira Fatima', 'father_phone' => '0335-8901234', 'mother_phone' => '0336-8901234', 'father_occ' => 'Government Officer', 'mother_occ' => 'Pharmacist', 'guardian' => 'Fatima Hussain', 'guardian_phone' => '0335-8901234'],
        ['class' => 'I', 'section' => 'Saturn', 'gender' => 'Male', 'admission' => 'ADM-2026-009', 'name' => 'Ibrahim Khan', 'dob' => '2020-02-14', 'father' => 'Khan Bahadur', 'mother' => 'Samina Khan', 'father_phone' => '0347-9012345', 'mother_phone' => '0348-9012345', 'father_occ' => 'Shopkeeper', 'mother_occ' => 'Homemaker', 'guardian' => 'Khan Bahadur', 'guardian_phone' => '0347-9012345'],
        ['class' => 'I', 'section' => 'Saturn', 'gender' => 'Female', 'admission' => 'ADM-2026-010', 'name' => 'Hafsa Rahman', 'dob' => '2019-08-19', 'father' => 'Abdul Rahman', 'mother' => 'Farida Rahman', 'father_phone' => '0314-0123456', 'mother_phone' => '0315-0123456', 'father_occ' => 'Mechanic', 'mother_occ' => 'Tailor', 'guardian' => 'Abdul Rahman', 'guardian_phone' => '0314-0123456'],
        
        ['class' => 'I', 'section' => 'Venus', 'gender' => 'Male', 'admission' => 'ADM-2026-011', 'name' => 'Bilal Ahmed', 'dob' => '2019-04-07', 'father' => 'Ahmed Nawaz', 'mother' => 'Zahida Ahmed', 'father_phone' => '0304-1234567', 'mother_phone' => '0305-1234567', 'father_occ' => 'Driver', 'mother_occ' => 'Homemaker', 'guardian' => 'Ahmed Nawaz', 'guardian_phone' => '0304-1234567'],
        ['class' => 'I', 'section' => 'Venus', 'gender' => 'Female', 'admission' => 'ADM-2026-012', 'name' => 'Amna Bibi', 'dob' => '2020-06-23', 'father' => 'Muhammad Yousuf', 'mother' => 'Razia Yousuf', 'father_phone' => '0325-2345678', 'mother_phone' => '0326-2345678', 'father_occ' => 'Carpenter', 'mother_occ' => 'Cook', 'guardian' => 'Muhammad Yousuf', 'guardian_phone' => '0325-2345678'],
        ['class' => 'I', 'section' => 'Venus', 'gender' => 'Male', 'admission' => 'ADM-2026-013', 'name' => 'Saad Abdullah', 'dob' => '2019-10-11', 'father' => 'Abdullah Jan', 'mother' => 'Sadia Abdullah', 'father_phone' => '0337-3456789', 'mother_phone' => '0338-3456789', 'father_occ' => 'Welder', 'mother_occ' => 'Homemaker', 'guardian' => 'Abdullah Jan', 'guardian_phone' => '0337-3456789'],
        ['class' => 'I', 'section' => 'Venus', 'gender' => 'Female', 'admission' => 'ADM-2026-014', 'name' => 'Esha Malik', 'dob' => '2020-04-03', 'father' => 'Malik Aslam', 'mother' => 'Noreen Malik', 'father_phone' => '0349-4567890', 'mother_phone' => '0350-4567890', 'father_occ' => 'Security Guard', 'mother_occ' => 'Cleaner', 'guardian' => 'Malik Aslam', 'guardian_phone' => '0349-4567890'],
        ['class' => 'I', 'section' => 'Venus', 'gender' => 'Male', 'admission' => 'ADM-2026-015', 'name' => 'Rayyan Shah', 'dob' => '2019-06-29', 'father' => 'Shah Jahan', 'mother' => 'Kiran Shah', 'father_phone' => '0316-5678901', 'mother_phone' => '0317-5678901', 'father_occ' => 'Farmer', 'mother_occ' => 'Homemaker', 'guardian' => 'Shah Jahan', 'guardian_phone' => '0316-5678901'],
        
        // Class II (Primary) - ~7-8 years old (born 2018-2019)
        ['class' => 'II', 'section' => 'Neptune', 'gender' => 'Female', 'admission' => 'ADM-2026-016', 'name' => 'Zara Ahmed', 'dob' => '2018-02-17', 'father' => 'Ahmed Hassan', 'mother' => 'Fozia Ahmed', 'father_phone' => '0306-6789012', 'mother_phone' => '0307-6789012', 'father_occ' => 'Bank Manager', 'mother_occ' => 'Lecturer', 'guardian' => 'Ahmed Hassan', 'guardian_phone' => '0306-6789012'],
        ['class' => 'II', 'section' => 'Neptune', 'gender' => 'Male', 'admission' => 'ADM-2026-017', 'name' => 'Hassan Ali', 'dob' => '2018-09-04', 'father' => 'Ali Akbar', 'mother' => 'Sadia Ali', 'father_phone' => '0327-7890123', 'mother_phone' => '0328-7890123', 'father_occ' => 'Architect', 'mother_occ' => 'Interior Designer', 'guardian' => 'Ali Akbar', 'guardian_phone' => '0327-7890123'],
        ['class' => 'II', 'section' => 'Neptune', 'gender' => 'Female', 'admission' => 'ADM-2026-018', 'name' => 'Mahnoor Fatima', 'dob' => '2019-01-28', 'father' => 'Fatima Abbas', 'mother' => 'Hira Fatima', 'father_phone' => '0339-8901234', 'mother_phone' => '0340-8901234', 'father_occ' => 'Lawyer', 'mother_occ' => 'HR Manager', 'guardian' => 'Fatima Abbas', 'guardian_phone' => '0339-8901234'],
        ['class' => 'II', 'section' => 'Neptune', 'gender' => 'Male', 'admission' => 'ADM-2026-019', 'name' => 'Abdul Rehman', 'dob' => '2018-12-12', 'father' => 'Rehman Ullah', 'mother' => 'Saima Rehman', 'father_phone' => '0351-9012345', 'mother_phone' => '0352-9012345', 'father_occ' => 'Journalist', 'mother_occ' => 'Writer', 'guardian' => 'Rehman Ullah', 'guardian_phone' => '0351-9012345'],
        ['class' => 'II', 'section' => 'Neptune', 'gender' => 'Female', 'admission' => 'ADM-2026-020', 'name' => 'Hira Khan', 'dob' => '2019-03-21', 'father' => 'Khan Saeed', 'mother' => 'Naila Khan', 'father_phone' => '0318-0123456', 'mother_phone' => '0319-0123456', 'father_occ' => 'Pilot', 'mother_occ' => 'Air Hostess', 'guardian' => 'Khan Saeed', 'guardian_phone' => '0318-0123456'],
        
        ['class' => 'II', 'section' => 'Mars', 'gender' => 'Male', 'admission' => 'ADM-2026-021', 'name' => 'Ali Haider', 'dob' => '2018-07-09', 'father' => 'Haider Ali', 'mother' => 'Zahra Haider', 'father_phone' => '0308-1234567', 'mother_phone' => '0309-1234567', 'father_occ' => 'Army Officer', 'mother_occ' => 'Doctor', 'guardian' => 'Haider Ali', 'guardian_phone' => '0308-1234567'],
        ['class' => 'II', 'section' => 'Mars', 'gender' => 'Female', 'admission' => 'ADM-2026-022', 'name' => 'Aisha Siddiqa', 'dob' => '2019-05-02', 'father' => 'Siddiq Ahmed', 'mother' => 'Ayesha Siddiq', 'father_phone' => '0329-2345678', 'mother_phone' => '0330-2345678', 'father_occ' => 'Professor', 'mother_occ' => 'Researcher', 'guardian' => 'Siddiq Ahmed', 'guardian_phone' => '0329-2345678'],
        ['class' => 'II', 'section' => 'Mars', 'gender' => 'Male', 'admission' => 'ADM-2026-023', 'name' => 'Musa Khan', 'dob' => '2018-11-16', 'father' => 'Khan Muhammad', 'mother' => 'Farzana Khan', 'father_phone' => '0341-3456789', 'mother_phone' => '0342-3456789', 'father_occ' => 'Contractor', 'mother_occ' => 'Homemaker', 'guardian' => 'Khan Muhammad', 'guardian_phone' => '0341-3456789'],
        ['class' => 'II', 'section' => 'Mars', 'gender' => 'Female', 'admission' => 'ADM-2026-024', 'name' => 'Noor Fatima', 'dob' => '2019-08-30', 'father' => 'Fatima Ali', 'mother' => 'Sana Fatima', 'father_phone' => '0353-4567890', 'mother_phone' => '0354-4567890', 'father_occ' => 'IT Specialist', 'mother_occ' => 'Graphic Designer', 'guardian' => 'Fatima Ali', 'guardian_phone' => '0353-4567890'],
        ['class' => 'II', 'section' => 'Mars', 'gender' => 'Male', 'admission' => 'ADM-2026-025', 'name' => 'Yusuf Ali', 'dob' => '2018-04-26', 'father' => 'Ali Hassan', 'mother' => 'Mehwish Ali', 'father_phone' => '0320-5678901', 'mother_phone' => '0321-5678901', 'father_occ' => 'Sales Manager', 'mother_occ' => 'Accountant', 'guardian' => 'Ali Hassan', 'guardian_phone' => '0320-5678901'],
    ];
    
    $db->beginTransaction();
    
    try {
        $insertStudent = $db->prepare('INSERT INTO students (admission_number, full_name, phone, date_of_birth, gender, guardian_name, guardian_phone) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $insertAdmission = $db->prepare('INSERT INTO student_admission_number_history (admission_number, student_id) VALUES (?, ?)');
        $insertEnrollment = $db->prepare('INSERT INTO student_enrollments (student_id, academic_year_id, section_id, status, starts_on) VALUES (?, ?, ?, "active", ?)');
        $insertFamily = $db->prepare('
            INSERT INTO student_family_profiles (student_id, father_name, father_phone, father_occupation, mother_name, mother_phone, mother_occupation, emergency_name, emergency_relationship, emergency_phone, home_address) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        
        $created = 0;
        $skipped = 0;
        
        foreach ($students as $student) {
            // Find section ID
            $sectionId = null;
            foreach ($sections as $section) {
                if ($section['class_name'] === $student['class'] && $section['section_name'] === $student['section']) {
                    $sectionId = (int)$section['id'];
                    break;
                }
            }
            
            if (!$sectionId) {
                echo "Section not found: {$student['class']} - {$student['section']}\n";
                $skipped++;
                continue;
            }
            
            // Check if admission number already exists
            $check = $db->prepare('SELECT id FROM students WHERE admission_number = ?');
            $check->execute([$student['admission']]);
            if ($check->fetch()) {
                echo "Skipping existing: {$student['admission']} - {$student['name']}\n";
                $skipped++;
                continue;
            }
            
            // Insert student
            $insertStudent->execute([
                $student['admission'],
                $student['name'],
                $student['father_phone'], // student phone = father phone for now
                $student['dob'],
                $student['gender'],
                $student['guardian'],
                $student['guardian_phone']
            ]);
            
            $studentId = (int)$db->lastInsertId();
            
            // Insert admission history
            $insertAdmission->execute([$student['admission'], $studentId]);
            
            // Insert enrollment
            $insertEnrollment->execute([$studentId, $yearId, $sectionId, $student['dob']]);
            
            // Insert family profile
            $insertFamily->execute([
                $studentId,
                $student['father'],
                $student['father_phone'],
                $student['father_occ'],
                $student['mother'],
                $student['mother_phone'],
                $student['mother_occ'],
                $student['father'], // emergency contact = father
                'Father',
                $student['father_phone'],
                'House 123, Street 5, Sector F-7, Islamabad' // default address
            ]);
            
            echo "Created: {$student['admission']} - {$student['name']} (Class {$student['class']} {$student['section']})\n";
            $created++;
        }
        
        $db->commit();
        echo "\n=== Summary ===\n";
        echo "Created: $created students\n";
        echo "Skipped: $skipped students\n";
        
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    
} catch (Throwable $error) {
    fwrite(STDERR, "Error: " . $error->getMessage() . "\n");
    error_log($error->__toString());
    exit(1);
}