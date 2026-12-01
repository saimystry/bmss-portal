<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $db = Database::connection();
    
    // Patterns to match demo students
    $patterns = [
        'ADM-2026-%',      // New mock students
        'DEMO-2026-%',     // Original demo students
    ];
    
    $db->beginTransaction();
    
    try {
        foreach ($patterns as $pattern) {
            // Find student IDs matching pattern
            $stmt = $db->prepare('SELECT id, admission_number FROM students WHERE admission_number LIKE ?');
            $stmt->execute([$pattern]);
            $students = $stmt->fetchAll();
            
            if (empty($students)) {
                echo "No students found matching pattern: $pattern\n";
                continue;
            }
            
            $ids = array_column($students, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            
            echo "Deleting " . count($ids) . " students matching $pattern:\n";
            foreach ($students as $s) {
                echo "  - {$s['admission_number']} (ID: {$s['id']})\n";
            }
            
            // Helper to execute delete with placeholders
            $executeDelete = function($sql) use ($db, $ids) {
                $stmt = $db->prepare($sql);
                $stmt->execute($ids);
            };
            
            // Delete in correct order (foreign key constraints)
            
            // 1. student_result_rows (via revisions -> result_sets -> offerings -> enrollments)
            $executeDelete("
                DELETE FROM student_result_rows 
                WHERE revision_id IN (
                    SELECT id FROM result_revisions 
                    WHERE result_set_id IN (
                        SELECT id FROM result_sets 
                        WHERE offering_id IN (
                            SELECT id FROM subject_offerings 
                            WHERE academic_year_id IN (
                                SELECT academic_year_id FROM student_enrollments WHERE student_id IN ($placeholders)
                            )
                        )
                    )
                )
            ");
            
            // 2. exam_attendance_cases
            $executeDelete("DELETE FROM exam_attendance_cases WHERE student_id IN ($placeholders)");
            
            // 3. student_enrollment_history
            $executeDelete("DELETE FROM student_enrollment_history WHERE student_id IN ($placeholders)");
            
            // 4. student_enrollments
            $executeDelete("DELETE FROM student_enrollments WHERE student_id IN ($placeholders)");
            
            // 5. student_family_profiles
            $executeDelete("DELETE FROM student_family_profiles WHERE student_id IN ($placeholders)");
            
            // 6. student_photos
            $executeDelete("DELETE FROM student_photos WHERE student_id IN ($placeholders)");
            
            // 7. student_support_notes
            $executeDelete("DELETE FROM student_support_notes WHERE student_id IN ($placeholders)");
            
            // 8. student_admission_number_history
            $executeDelete("DELETE FROM student_admission_number_history WHERE student_id IN ($placeholders)");
            
            // 9. admission_applications (if linked via student_id)
            $executeDelete("DELETE FROM admission_applications WHERE student_id IN ($placeholders)");
            
            // 10. admission_fee_challans (via enrollment)
            $executeDelete("
                DELETE FROM admission_fee_challans 
                WHERE enrollment_id IN (
                    SELECT id FROM student_enrollments WHERE student_id IN ($placeholders)
                )
            ");
            
            // 11. admission_fee_payments (via challan)
            $executeDelete("
                DELETE FROM admission_fee_payments 
                WHERE challan_id IN (
                    SELECT id FROM admission_fee_challans WHERE enrollment_id IN (
                        SELECT id FROM student_enrollments WHERE student_id IN ($placeholders)
                    )
                )
            ");
            
            // 12. monthly_fee_vouchers
            $executeDelete("DELETE FROM monthly_fee_vouchers WHERE student_id IN ($placeholders)");
            
            // 13. monthly_fee_payments (via voucher)
            $executeDelete("
                DELETE FROM monthly_fee_payments 
                WHERE voucher_id IN (
                    SELECT id FROM monthly_fee_vouchers WHERE student_id IN ($placeholders)
                )
            ");
            
            // 14. students (last)
            $executeDelete("DELETE FROM students WHERE id IN ($placeholders)");
            
            echo "  Deleted successfully\n";
        }
        
        $db->commit();
        echo "\n=== All demo students removed ===\n";
        
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    
} catch (Throwable $error) {
    fwrite(STDERR, "Error: " . $error->getMessage() . "\n");
    error_log($error->__toString());
    exit(1);
}