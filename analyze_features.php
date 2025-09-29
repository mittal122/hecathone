<?php
// Comprehensive feature analysis script
require_once 'config/config.php';

echo "📊 STUDENT PORTAL FEATURE ANALYSIS\n";
echo str_repeat("=", 60) . "\n\n";

// Check all database tables
try {
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "📁 Database Tables Found:\n";
    foreach ($tables as $table) {
        echo "   ✅ $table\n";
    }
    echo "\n";
} catch (Exception $e) {
    echo "❌ Database error: " . $e->getMessage() . "\n";
}

// Check PHP files structure
$directories = ['admin', 'student', 'auth', 'api'];
$all_files = [];

foreach ($directories as $dir) {
    if (is_dir($dir)) {
        $files = glob("$dir/*.php");
        $all_files[$dir] = $files;
        echo "📂 $dir/ directory: " . count($files) . " PHP files\n";
        foreach ($files as $file) {
            echo "   📄 " . basename($file) . "\n";
        }
        echo "\n";
    }
}

// Count features by checking file existence and functionality
$feature_count = [
    'auth' => count($all_files['auth'] ?? []),
    'admin' => count($all_files['admin'] ?? []),
    'student' => count($all_files['student'] ?? []),
    'api' => count($all_files['api'] ?? []),
    'tables' => count($tables ?? [])
];

echo "📈 Feature Count Summary:\n";
echo "   🔐 Authentication: {$feature_count['auth']} files\n";
echo "   👩‍💼 Admin Features: {$feature_count['admin']} files\n";
echo "   👨‍🎓 Student Features: {$feature_count['student']} files\n";
echo "   🔌 API Endpoints: {$feature_count['api']} files\n";
echo "   🗃️ Database Tables: {$feature_count['tables']} tables\n";

$total_files = array_sum(array_map('count', $all_files));
echo "\n📊 Total Implementation: $total_files PHP files across all modules\n";
?>