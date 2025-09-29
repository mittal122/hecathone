<?php
require_once 'config/config.php';

try {
    // Read the SQL file
    $sql_file = 'sql/academic_management_tables.sql';
    if (!file_exists($sql_file)) {
        die("SQL file not found: $sql_file\n");
    }
    
    $sql_content = file_get_contents($sql_file);
    if ($sql_content === false) {
        die("Could not read SQL file\n");
    }
    
    // Split by semicolon to get individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql_content)));
    
    echo "Starting database migration...\n";
    
    $executed = 0;
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0) {
            continue;
        }
        
        try {
            $stmt = $pdo->prepare($statement);
            $stmt->execute();
            $executed++;
            echo "✓ Executed statement $executed\n";
        } catch (Exception $e) {
            // Check if it's a "table already exists" error
            if (strpos($e->getMessage(), 'already exists') !== false) {
                echo "⚠ Table already exists - skipping\n";
            } else {
                echo "✗ Error executing statement: " . $e->getMessage() . "\n";
                echo "Statement: " . substr($statement, 0, 100) . "...\n";
            }
        }
    }
    
    echo "\nDatabase migration completed! Executed $executed statements.\n";
    
    // Verify tables were created
    $tables = ['courses', 'course_enrollments', 'assignments', 'assignment_submissions', 
               'attendance_sessions', 'attendance_records', 'grade_categories', 'academic_events'];
    
    echo "\nVerifying tables:\n";
    foreach ($tables as $table) {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
            if ($stmt->fetch()) {
                echo "✓ Table '$table' exists\n";
            } else {
                echo "✗ Table '$table' not found\n";
            }
        } catch (Exception $e) {
            echo "✗ Error checking table '$table': " . $e->getMessage() . "\n";
        }
    }
    
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
?>