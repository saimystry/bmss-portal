<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $db = Database::connection();
    
    // Get all students
    $students = $db->query('SELECT id, full_name, gender FROM students ORDER BY id')->fetchAll();
    
    if (empty($students)) {
        echo "No students found.\n";
        exit(0);
    }
    
    echo "Generating photos for " . count($students) . " students...\n";
    
    $db->beginTransaction();
    
    try {
        $insertPhoto = $db->prepare('INSERT INTO student_photos (student_id, photo_data) VALUES (?, ?) ON DUPLICATE KEY UPDATE photo_data = VALUES(photo_data)');
        
        foreach ($students as $student) {
            // Generate initials from name
            $nameParts = explode(' ', trim($student['full_name']));
            $initials = '';
            foreach ($nameParts as $part) {
                if ($part !== '') {
                    $initials .= mb_substr($part, 0, 1);
                }
            }
            $initials = strtoupper(mb_substr($initials, 0, 2));
            
            // Generate color based on gender/name hash
            $hash = crc32($student['full_name']);
            $hue = $hash % 360;
            
            $pngData = generateAvatarPng($initials, $hue, $student['gender']);
            
            // Check size constraint (max 200KB)
            if (strlen($pngData) > 200000) {
                echo "Warning: Photo for {$student['full_name']} exceeds 200KB, skipping\n";
                continue;
            }
            
            $insertPhoto->execute([$student['id'], $pngData]);
            echo "  Added photo for: {$student['full_name']} (Initials: $initials)\n";
        }
        
        $db->commit();
        echo "\n=== All student photos added ===\n";
        
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    
} catch (Throwable $error) {
    fwrite(STDERR, "Error: " . $error->getMessage() . "\n");
    error_log($error->__toString());
    exit(1);
}

function generateAvatarPng(string $initials, int $hue, string $gender): string
{
    $size = 200;
    $img = imagecreatetruecolor($size, $size);
    
    // Background color based on hue
    $bgColor = hsvToRgb($hue, 40, 90);
    $bg = imagecolorallocate($img, $bgColor[0], $bgColor[1], $bgColor[2]);
    imagefill($img, 0, 0, $bg);
    
    // Circle background
    $circleColor = hsvToRgb($hue, 60, 70);
    $circle = imagecolorallocate($img, $circleColor[0], $circleColor[1], $circleColor[2]);
    imagefilledellipse($img, $size/2, $size/2, (int)($size * 0.7), (int)($size * 0.7), $circle);
    
    // Text color (white or dark based on background brightness)
    $brightness = ($circleColor[0] * 299 + $circleColor[1] * 587 + $circleColor[2] * 114) / 1000;
    $textColor = $brightness > 128 ? imagecolorallocate($img, 50, 50, 50) : imagecolorallocate($img, 255, 255, 255);
    
    // Add initials text
    $fontSize = 5; // GD built-in font 5 is largest
    $textWidth = imagefontwidth($fontSize) * strlen($initials);
    $textHeight = imagefontheight($fontSize);
    $x = (int)(($size - $textWidth) / 2);
    $y = (int)(($size - $textHeight) / 2);
    
    imagestring($img, $fontSize, $x, $y, $initials, $textColor);
    
    // Output to string
    ob_start();
    imagepng($img, null, 6); // compression level 6
    $pngData = ob_get_clean();
    
    imagedestroy($img);
    
    return $pngData;
}

function hsvToRgb(int $h, int $s, int $v): array
{
    $h = $h / 360;
    $s = $s / 100;
    $v = $v / 100;
    
    $c = $v * $s;
    $x = $c * (1 - abs(fmod($h * 6, 2) - 1));
    $m = $v - $c;
    
    if ($h < 1/6) { $r = $c; $g = $x; $b = 0; }
    elseif ($h < 2/6) { $r = $x; $g = $c; $b = 0; }
    elseif ($h < 3/6) { $r = 0; $g = $c; $b = $x; }
    elseif ($h < 4/6) { $r = 0; $g = $x; $b = $c; }
    elseif ($h < 5/6) { $r = $x; $g = 0; $b = $c; }
    else { $r = $c; $g = 0; $b = $x; }
    
    return [
        (int)(($r + $m) * 255),
        (int)(($g + $m) * 255),
        (int)(($b + $m) * 255)
    ];
}