<?php
require_once 'config/config.php';

try {
    echo "Testing student courses page query...\n";
    
    // Test query for courses (simulate student ID 1)
    $test_student_id = 1;
    $test_user_id = 1;
    
    $sql = "SELECT c.*, ce.enrollment_date, ce.status as enrollment_status,
                   COUNT(DISTINCT a.id) as total_assignments,
                   COUNT(DISTINCT CASE WHEN asub.status = 'submitted' OR asub.status = 'graded' THEN asub.id END) as submitted_assignments,
                   COUNT(DISTINCT CASE WHEN asub.status = 'graded' THEN asub.id END) as graded_assignments,
                   AVG(CASE WHEN asub.status = 'graded' AND a.total_points > 0 
                       THEN (asub.grade / a.total_points) * 100 END) as avg_grade
            FROM course_enrollments ce
            JOIN courses c ON ce.course_id = c.id
            LEFT JOIN assignments a ON c.id = a.course_id
            LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
            WHERE ce.student_id = ? AND ce.status = 'enrolled'
            GROUP BY c.id, ce.id
            ORDER BY c.course_code";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$test_user_id, $test_student_id]);
    $courses = $stmt->fetchAll();
    
    echo "✅ Query executed successfully!\n";
    echo "Found " . count($courses) . " enrolled courses.\n";
    
    if (!empty($courses)) {
        echo "\nFirst course details:\n";
        $first_course = $courses[0];
        foreach ($first_course as $key => $value) {
            echo "  $key: $value\n";
        }
    }
    
    echo "\n" . str_repeat("-", 50) . "\n";
    
    // Test recent assignments query
    $recent_sql = "SELECT a.*, c.course_code, c.course_name,
                          asub.status as submission_status, asub.submitted_at, asub.grade,
                          CASE WHEN a.due_date < NOW() THEN 1 ELSE 0 END as is_overdue
                   FROM assignments a
                   JOIN courses c ON a.course_id = c.id
                   JOIN course_enrollments ce ON c.id = ce.course_id
                   LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
                   WHERE ce.student_id = ? AND ce.status = 'enrolled'
                   ORDER BY a.due_date ASC
                   LIMIT 10";
    
    $recent_stmt = $pdo->prepare($recent_sql);
    $recent_stmt->execute([$test_user_id, $test_student_id]);
    $assignments = $recent_stmt->fetchAll();
    
    echo "✅ Recent assignments query executed successfully!\n";
    echo "Found " . count($assignments) . " assignments.\n";
    
    echo "\n✅ All queries are working properly!\n";
    echo "The courses page should now load without errors.\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>