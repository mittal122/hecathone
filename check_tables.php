<?php
require_once 'config/config.php';

try {
    // Check if assignments table exists and show its structure
    echo "Checking assignments table structure...\n";
    $stmt = $pdo->prepare("DESCRIBE assignments");
    $stmt->execute();
    $columns = $stmt->fetchAll();
    
    if (empty($columns)) {
        echo "❌ Assignments table does not exist!\n";
    } else {
        echo "✅ Assignments table exists with these columns:\n";
        foreach ($columns as $column) {
            echo "  - " . $column['Field'] . " (" . $column['Type'] . ")\n";
        }
    }
    
    echo "\n" . str_repeat("-", 50) . "\n";
    
    // Check other academic tables
    $tables = ['courses', 'course_enrollments', 'assignment_submissions', 'attendance_sessions', 'attendance_records'];
    
    foreach ($tables as $table) {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
            if ($stmt->fetch()) {
                echo "✅ Table '$table' exists\n";
                
                // Show column count
                $stmt = $pdo->query("DESCRIBE $table");
                $cols = $stmt->fetchAll();
                echo "   Columns: " . count($cols) . "\n";
            } else {
                echo "❌ Table '$table' does not exist\n";
            }
        } catch (Exception $e) {
            echo "❌ Error checking table '$table': " . $e->getMessage() . "\n";
        }
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>