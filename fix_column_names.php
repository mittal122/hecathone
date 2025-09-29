<?php
// Fix all student pages to use correct database column names

$files_to_fix = [
    'student/assignments.php',
    'student/assignment-detail.php', 
    'student/course-detail.php',
    'student/schedule.php'
];

foreach ($files_to_fix as $file) {
    if (file_exists($file)) {
        echo "Fixing $file...\n";
        
        $content = file_get_contents($file);
        
        // Replace points_awarded with grade
        $content = str_replace('points_awarded', 'grade', $content);
        
        // Save the file
        file_put_contents($file, $content);
        
        echo "✅ Fixed $file\n";
    } else {
        echo "❌ File not found: $file\n";
    }
}

echo "\n✅ All files have been updated to use correct column names!\n";
?>