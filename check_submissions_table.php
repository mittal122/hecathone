<?php
require_once 'config/config.php';

try {
    echo "Checking assignment_submissions table structure...\n";
    $stmt = $pdo->query("DESCRIBE assignment_submissions");
    $columns = $stmt->fetchAll();
    
    echo "assignment_submissions table columns:\n";
    foreach ($columns as $column) {
        echo "  - " . $column['Field'] . " (" . $column['Type'] . ")\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>