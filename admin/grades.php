<?php
require_once '../config/config.php';
require_admin();

$page_title = 'Grade Reports';

// Get courses for filter
$course_stmt = $pdo->prepare("SELECT id, course_code, course_name FROM courses WHERE status = 'active' ORDER BY course_code");
$course_stmt->execute();
$courses = $course_stmt->fetchAll();

// Get filters
$course_filter = $_GET['course'] ?? '';
$student_filter = $_GET['student'] ?? '';

// Build query conditions
$where_conditions = ['1=1'];
$params = [];

if (!empty($course_filter)) {
    $where_conditions[] = "c.id = ?";
    $params[] = $course_filter;
}

if (!empty($student_filter)) {
    $where_conditions[] = "(sp.first_name LIKE ? OR sp.last_name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$student_filter%";
    $params[] = "%$student_filter%";
    $params[] = "%$student_filter%";
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get grade data with student and course information
$sql = "SELECT 
            c.course_code, c.course_name,
            u.email, sp.first_name, sp.last_name, sp.student_id,
            COUNT(asub.id) as total_assignments,
            COUNT(CASE WHEN asub.status = 'graded' THEN 1 END) as graded_assignments,
            AVG(CASE WHEN asub.status = 'graded' AND a.max_points > 0 
                THEN (asub.points_awarded / a.max_points) * 100 END) as avg_grade,
            SUM(CASE WHEN asub.status = 'graded' THEN asub.points_awarded ELSE 0 END) as total_points_earned,
            SUM(CASE WHEN asub.status = 'graded' THEN a.max_points ELSE 0 END) as total_points_possible
        FROM courses c
        JOIN course_enrollments ce ON c.id = ce.course_id
        JOIN student_profiles sp ON ce.student_id = sp.id
        JOIN users u ON sp.user_id = u.id
        LEFT JOIN assignments a ON c.id = a.course_id
        LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = u.id
        $where_clause
        GROUP BY c.id, u.id
        HAVING COUNT(asub.id) > 0 OR COUNT(a.id) > 0
        ORDER BY c.course_code, sp.last_name, sp.first_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$grade_data = $stmt->fetchAll();

// Calculate overall statistics
$overall_stats = [
    'total_students' => 0,
    'avg_completion_rate' => 0,
    'avg_grade' => 0,
    'grade_distribution' => ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0]
];

if (!empty($grade_data)) {
    $overall_stats['total_students'] = count($grade_data);
    $completion_rates = [];
    $grades = [];
    
    foreach ($grade_data as $row) {
        if ($row['total_assignments'] > 0) {
            $completion_rates[] = ($row['graded_assignments'] / $row['total_assignments']) * 100;
        }
        
        if ($row['avg_grade'] !== null && $row['avg_grade'] > 0) {
            $grades[] = $row['avg_grade'];
            
            // Grade distribution
            if ($row['avg_grade'] >= 90) $overall_stats['grade_distribution']['A']++;
            elseif ($row['avg_grade'] >= 80) $overall_stats['grade_distribution']['B']++;
            elseif ($row['avg_grade'] >= 70) $overall_stats['grade_distribution']['C']++;
            elseif ($row['avg_grade'] >= 60) $overall_stats['grade_distribution']['D']++;
            else $overall_stats['grade_distribution']['F']++;
        }
    }
    
    if (!empty($completion_rates)) {
        $overall_stats['avg_completion_rate'] = array_sum($completion_rates) / count($completion_rates);
    }
    
    if (!empty($grades)) {
        $overall_stats['avg_grade'] = array_sum($grades) / count($grades);
    }
}

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">Grade Reports</h4>
            <p class="text-muted mb-0">View and analyze student performance across courses</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-success" onclick="exportToCSV()">
                <i class="fas fa-download me-2"></i>Export CSV
            </button>
            <button class="btn btn-outline-primary" onclick="printReport()">
                <i class="fas fa-print me-2"></i>Print Report
            </button>
        </div>
    </div>

    <!-- Overall Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-users fa-2x text-primary mb-2"></i>
                    <h5 class="mb-1"><?php echo $overall_stats['total_students']; ?></h5>
                    <small class="text-muted">Total Students</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-chart-line fa-2x text-success mb-2"></i>
                    <h5 class="mb-1"><?php echo number_format($overall_stats['avg_grade'], 1); ?>%</h5>
                    <small class="text-muted">Average Grade</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-tasks fa-2x text-info mb-2"></i>
                    <h5 class="mb-1"><?php echo number_format($overall_stats['avg_completion_rate'], 1); ?>%</h5>
                    <small class="text-muted">Completion Rate</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-medal fa-2x text-warning mb-2"></i>
                    <h5 class="mb-1"><?php echo $overall_stats['grade_distribution']['A']; ?></h5>
                    <small class="text-muted">A Grade Students</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Grade Distribution Chart -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-chart-pie me-2"></i>Grade Distribution</h6>
                </div>
                <div class="card-body">
                    <canvas id="gradeDistributionChart" style="max-height: 300px;"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Performance Summary</h6>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <?php foreach ($overall_stats['grade_distribution'] as $grade => $count): ?>
                            <div class="col-6">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="badge bg-<?php echo $grade === 'A' ? 'success' : ($grade === 'F' ? 'danger' : 'secondary'); ?> me-2">
                                        <?php echo $grade; ?>
                                    </span>
                                    <span><?php echo $count; ?> students</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Course</label>
                    <select class="form-control" name="course">
                        <option value="">All Courses</option>
                        <?php foreach ($courses as $course): ?>
                            <option value="<?php echo $course['id']; ?>" 
                                    <?php echo $course_filter == $course['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Search Student</label>
                    <input type="text" class="form-control" name="student" 
                           value="<?php echo htmlspecialchars($student_filter); ?>" 
                           placeholder="Search by name or email...">
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="fas fa-search"></i> Filter Results
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Grade Data Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="gradeTable">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Course</th>
                            <th>Assignments</th>
                            <th>Completion</th>
                            <th>Points</th>
                            <th>Average Grade</th>
                            <th>Letter Grade</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($grade_data)): ?>
                            <?php foreach ($grade_data as $row): ?>
                                <?php
                                $completion_rate = $row['total_assignments'] > 0 ? 
                                    ($row['graded_assignments'] / $row['total_assignments']) * 100 : 0;
                                $avg_grade = $row['avg_grade'] ?? 0;
                                
                                // Determine letter grade
                                if ($avg_grade >= 90) $letter_grade = 'A';
                                elseif ($avg_grade >= 80) $letter_grade = 'B';
                                elseif ($avg_grade >= 70) $letter_grade = 'C';
                                elseif ($avg_grade >= 60) $letter_grade = 'D';
                                else $letter_grade = 'F';
                                
                                // Determine status
                                if ($completion_rate < 50) $status = 'At Risk';
                                elseif ($avg_grade < 60) $status = 'Needs Improvement';
                                elseif ($avg_grade >= 90) $status = 'Excellent';
                                else $status = 'Good';
                                ?>
                                <tr>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($row['email']); ?></small>
                                            <br><small class="text-muted">ID: <?php echo htmlspecialchars($row['student_id']); ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-info"><?php echo htmlspecialchars($row['course_code']); ?></span>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($row['course_name']); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo $row['graded_assignments']; ?>/<?php echo $row['total_assignments']; ?></strong>
                                        <br><small class="text-muted">Submitted</small>
                                    </td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-<?php echo $completion_rate >= 80 ? 'success' : ($completion_rate >= 60 ? 'warning' : 'danger'); ?>" 
                                                 style="width: <?php echo $completion_rate; ?>%">
                                                <?php echo number_format($completion_rate, 1); ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?php echo number_format($row['total_points_earned'], 1); ?></strong>
                                        <br><small class="text-muted">of <?php echo number_format($row['total_points_possible'], 1); ?></small>
                                    </td>
                                    <td>
                                        <strong class="text-<?php echo $avg_grade >= 90 ? 'success' : ($avg_grade >= 70 ? 'warning' : 'danger'); ?>">
                                            <?php echo number_format($avg_grade, 1); ?>%
                                        </strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $letter_grade === 'A' ? 'success' : ($letter_grade === 'F' ? 'danger' : 'secondary'); ?>">
                                            <?php echo $letter_grade; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $status === 'Excellent' ? 'success' : ($status === 'At Risk' ? 'danger' : 'warning'); ?>">
                                            <?php echo $status; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <i class="fas fa-chart-line fa-2x text-muted mb-2"></i>
                                    <p class="text-muted">No grade data found</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Grade Distribution Chart
const ctx = document.getElementById('gradeDistributionChart').getContext('2d');
new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: ['A', 'B', 'C', 'D', 'F'],
        datasets: [{
            data: [
                <?php echo $overall_stats['grade_distribution']['A']; ?>,
                <?php echo $overall_stats['grade_distribution']['B']; ?>,
                <?php echo $overall_stats['grade_distribution']['C']; ?>,
                <?php echo $overall_stats['grade_distribution']['D']; ?>,
                <?php echo $overall_stats['grade_distribution']['F']; ?>
            ],
            backgroundColor: [
                '#22c55e', // Green for A
                '#3b82f6', // Blue for B  
                '#f59e0b', // Amber for C
                '#f97316', // Orange for D
                '#ef4444'  // Red for F
            ]
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

function exportToCSV() {
    // Simple CSV export functionality
    const table = document.getElementById('gradeTable');
    const rows = table.querySelectorAll('tr');
    let csv = [];
    
    for (let i = 0; i < rows.length; i++) {
        const row = [], cols = rows[i].querySelectorAll('td, th');
        for (let j = 0; j < cols.length; j++) {
            row.push(cols[j].innerText.replace(/,/g, ';'));
        }
        csv.push(row.join(','));
    }
    
    const csvFile = new Blob([csv.join('\n')], {type: 'text/csv'});
    const downloadLink = document.createElement('a');
    downloadLink.download = 'grade_report.csv';
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = 'none';
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
}

function printReport() {
    window.print();
}
</script>

<?php include '../includes/footer.php'; ?>