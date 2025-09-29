<?php
require_once '../config/config.php';
require_student();

$course_id = (int)($_GET['id'] ?? 0);
if (!$course_id) {
    header('Location: courses.php');
    exit;
}

// Get current student's profile
$stmt = $pdo->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student_profile = $stmt->fetch();

if (!$student_profile) {
    header('Location: ' . BASE_URL . 'student/profile.php');
    exit;
}

// Get course details and enrollment status
$sql = "SELECT c.*, ce.enrollment_date, ce.status as enrollment_status
        FROM courses c
        LEFT JOIN course_enrollments ce ON c.id = ce.course_id AND ce.student_id = ?
        WHERE c.id = ?";

$stmt = $pdo->prepare($sql);
$stmt->execute([$student_profile['id'], $course_id]);
$course = $stmt->fetch();

if (!$course) {
    header('Location: courses.php');
    exit;
}

$page_title = $course['course_name'];

// Get course assignments with submission status
$assignments_sql = "SELECT a.*, 
                           asub.status as submission_status, asub.submitted_at, asub.grade,
                           CASE WHEN a.due_date < NOW() THEN 1 ELSE 0 END as is_overdue
                    FROM assignments a
                    LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
                    WHERE a.course_id = ?
                    ORDER BY a.due_date ASC";

$assignments_stmt = $pdo->prepare($assignments_sql);
$assignments_stmt->execute([$_SESSION['user_id'], $course_id]);
$assignments = $assignments_stmt->fetchAll();

// Calculate course statistics
$stats = [
    'total_assignments' => count($assignments),
    'submitted' => 0,
    'graded' => 0,
    'overdue' => 0,
    'avg_grade' => 0,
    'total_points_earned' => 0,
    'total_points_possible' => 0
];

foreach ($assignments as $assignment) {
    if ($assignment['submission_status'] === 'graded') {
        $stats['graded']++;
        $stats['total_points_earned'] += $assignment['grade'];
        $stats['total_points_possible'] += $assignment['total_points'];
    } elseif ($assignment['submission_status'] === 'submitted') {
        $stats['submitted']++;
    } elseif ($assignment['is_overdue']) {
        $stats['overdue']++;
    }
}

if ($stats['total_points_possible'] > 0) {
    $stats['avg_grade'] = ($stats['total_points_earned'] / $stats['total_points_possible']) * 100;
}

// Get recent attendance for this course
$attendance_sql = "SELECT ats.session_date, ats.topic, ats.session_type,
                          ar.status as attendance_status, ar.marked_at
                   FROM attendance_sessions ats
                   LEFT JOIN attendance_records ar ON ats.id = ar.session_id AND ar.student_id = ?
                   WHERE ats.course_id = ?
                   ORDER BY ats.session_date DESC
                   LIMIT 10";

$attendance_stmt = $pdo->prepare($attendance_sql);
$attendance_stmt->execute([$_SESSION['user_id'], $course_id]);
$attendance_records = $attendance_stmt->fetchAll();

// Get course materials/documents
$materials_sql = "SELECT * FROM documents 
                  WHERE course_id = ? AND is_active = 1
                  ORDER BY uploaded_at DESC
                  LIMIT 10";

$materials_stmt = $pdo->prepare($materials_sql);
$materials_stmt->execute([$course_id]);
$course_materials = $materials_stmt->fetchAll();

// Get upcoming assignments (next 5)
$upcoming_sql = "SELECT a.*, 
                        asub.status as submission_status,
                        DATEDIFF(a.due_date, NOW()) as days_until_due
                 FROM assignments a
                 LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
                 WHERE a.course_id = ? AND a.due_date > NOW()
                 ORDER BY a.due_date ASC
                 LIMIT 5";

$upcoming_stmt = $pdo->prepare($upcoming_sql);
$upcoming_stmt->execute([$_SESSION['user_id'], $course_id]);
$upcoming_assignments = $upcoming_stmt->fetchAll();

// Get course classmates count
$classmates_sql = "SELECT COUNT(*) as total_students
                   FROM course_enrollments ce
                   JOIN users u ON ce.student_id = u.id
                   WHERE ce.course_id = ? AND ce.status = 'enrolled' AND u.id != ?";

$classmates_stmt = $pdo->prepare($classmates_sql);
$classmates_stmt->execute([$course_id, $_SESSION['user_id']]);
$classmates_count = $classmates_stmt->fetch()['total_students'];

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1"><?php echo htmlspecialchars($course['course_name']); ?></h4>
            <p class="text-muted mb-0">
                <span class="badge bg-info"><?php echo htmlspecialchars($course['course_code']); ?></span>
                <span class="badge bg-secondary ms-2"><?php echo $course['credits']; ?> Credits</span>
                <?php if ($course['enrollment_status'] === 'enrolled'): ?>
                    <span class="badge bg-success ms-2">Enrolled</span>
                <?php endif; ?>
                <span class="badge bg-light text-dark ms-2">
                    <i class="fas fa-users me-1"></i><?php echo $classmates_count; ?> Classmates
                </span>
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="assignments.php?course=<?php echo $course_id; ?>" class="btn btn-outline-primary btn-sm">
                <i class="fas fa-tasks me-1"></i>All Assignments
            </a>
            <a href="schedule.php?course=<?php echo $course_id; ?>" class="btn btn-outline-info btn-sm">
                <i class="fas fa-calendar me-1"></i>Schedule
            </a>
            <a href="courses.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i>Back
            </a>
        </div>
    </div>

    <?php if ($course['enrollment_status'] !== 'enrolled'): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            You are not enrolled in this course. Please contact your academic advisor for enrollment assistance.
        </div>
    <?php endif; ?>

    <!-- Course Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-clipboard-list fa-2x text-primary mb-2"></i>
                    <h5 class="mb-1"><?php echo $stats['total_assignments']; ?></h5>
                    <small class="text-muted">Total Assignments</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                    <h5 class="mb-1"><?php echo $stats['graded']; ?></h5>
                    <small class="text-muted">Graded</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-chart-line fa-2x text-info mb-2"></i>
                    <h5 class="mb-1"><?php echo number_format($stats['avg_grade'], 1); ?>%</h5>
                    <small class="text-muted">Average Grade</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-exclamation-triangle fa-2x text-danger mb-2"></i>
                    <h5 class="mb-1"><?php echo $stats['overdue']; ?></h5>
                    <small class="text-muted">Overdue</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Upcoming Assignments Alert -->
    <?php if (!empty($upcoming_assignments)): ?>
        <div class="alert alert-info border-0 shadow-sm mb-4">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="alert-heading mb-1">
                        <i class="fas fa-clock me-2"></i>Upcoming Assignments
                    </h6>
                    <div class="row">
                        <?php foreach (array_slice($upcoming_assignments, 0, 3) as $upcoming): ?>
                            <div class="col-md-4 mb-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong class="small"><?php echo htmlspecialchars($upcoming['title']); ?></strong>
                                        <br><small class="text-muted">
                                            Due in <?php echo $upcoming['days_until_due']; ?> day(s)
                                        </small>
                                    </div>
                                    <a href="assignment-detail.php?id=<?php echo $upcoming['id']; ?>" 
                                       class="btn btn-sm btn-outline-primary">View</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <a href="assignments.php?course=<?php echo $course_id; ?>" class="btn btn-primary">
                    View All <span class="badge bg-white text-primary ms-1"><?php echo count($upcoming_assignments); ?></span>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Course Information -->
        <div class="col-lg-8">
            <!-- Course Details -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Course Information</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Course Code:</strong> <?php echo htmlspecialchars($course['course_code']); ?></p>
                            <p><strong>Credits:</strong> <?php echo $course['credits']; ?></p>
                            <p><strong>Department:</strong> <?php echo htmlspecialchars($course['department'] ?: 'N/A'); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Semester:</strong> <?php echo htmlspecialchars($course['semester'] . ' ' . $course['academic_year']); ?></p>
                            <p><strong>Max Students:</strong> <?php echo $course['max_students']; ?></p>
                            <?php if ($course['enrollment_date']): ?>
                                <p><strong>Enrolled:</strong> <?php echo date('M j, Y', strtotime($course['enrollment_date'])); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($course['description']): ?>
                        <div class="mt-3">
                            <strong>Description:</strong>
                            <p class="mt-2"><?php echo nl2br(htmlspecialchars($course['description'])); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Assignments -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="fas fa-tasks me-2"></i>Assignments</h6>
                    <a href="assignments.php?course=<?php echo $course_id; ?>" class="btn btn-sm btn-outline-primary">
                        View All
                    </a>
                </div>
                <div class="card-body">
                    <?php if (!empty($assignments)): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Assignment</th>
                                        <th>Type</th>
                                        <th>Due Date</th>
                                        <th>Points</th>
                                        <th>Status</th>
                                        <th>Grade</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments as $assignment): ?>
                                        <?php
                                        $due_date = new DateTime($assignment['due_date']);
                                        
                                        if ($assignment['submission_status'] === 'graded') {
                                            $status_badge = 'success';
                                            $status_text = 'Graded';
                                        } elseif ($assignment['submission_status'] === 'submitted') {
                                            $status_badge = 'info';
                                            $status_text = 'Submitted';
                                        } elseif ($assignment['is_overdue']) {
                                            $status_badge = 'danger';
                                            $status_text = 'Overdue';
                                        } else {
                                            $status_badge = 'warning';
                                            $status_text = 'Pending';
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($assignment['title']); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary">
                                                    <?php echo ucfirst($assignment['type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="<?php echo $assignment['is_overdue'] ? 'text-danger' : ''; ?>">
                                                    <?php echo $due_date->format('M j, Y'); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $assignment['total_points']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $status_badge; ?>">
                                                    <?php echo $status_text; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($assignment['submission_status'] === 'graded'): ?>
                                                    <strong class="text-success">
                                                        <?php echo $assignment['grade']; ?>/<?php echo $assignment['total_points']; ?>
                                                    </strong>
                                                    <br><small class="text-muted">
                                                        <?php echo number_format(($assignment['grade'] / $assignment['total_points']) * 100, 1); ?>%
                                                    </small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="assignment-detail.php?id=<?php echo $assignment['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-clipboard-list fa-2x text-muted mb-2"></i>
                            <p class="text-muted">No assignments found for this course</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Course Materials -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="fas fa-folder-open me-2"></i>Course Materials</h6>
                    <small class="text-muted"><?php echo count($course_materials); ?> files</small>
                </div>
                <div class="card-body">
                    <?php if (!empty($course_materials)): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($course_materials as $material): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-file-<?php echo pathinfo($material['file_path'], PATHINFO_EXTENSION) === 'pdf' ? 'pdf' : 'alt'; ?> fa-lg text-primary me-3"></i>
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($material['title']); ?></h6>
                                            <small class="text-muted">
                                                Uploaded <?php echo date('M j, Y', strtotime($material['uploaded_at'])); ?>
                                                <?php if ($material['description']): ?>
                                                    • <?php echo htmlspecialchars($material['description']); ?>
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <a href="<?php echo BASE_URL . $material['file_path']; ?>" 
                                           class="btn btn-sm btn-outline-primary" target="_blank">
                                            <i class="fas fa-eye me-1"></i>View
                                        </a>
                                        <a href="<?php echo BASE_URL . $material['file_path']; ?>" 
                                           class="btn btn-sm btn-outline-secondary" download>
                                            <i class="fas fa-download me-1"></i>Download
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-folder-open fa-2x text-muted mb-2"></i>
                            <p class="text-muted">No course materials available yet</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <a href="assignments.php?course=<?php echo $course_id; ?>" 
                               class="btn btn-outline-primary w-100">
                                <i class="fas fa-tasks me-2"></i>View All Assignments
                            </a>
                        </div>
                        <div class="col-md-6">
                            <a href="schedule.php?course=<?php echo $course_id; ?>" 
                               class="btn btn-outline-info w-100">
                                <i class="fas fa-calendar-alt me-2"></i>Class Schedule
                            </a>
                        </div>
                        <div class="col-md-6">
                            <button class="btn btn-outline-success w-100" onclick="showGradeCalculator()">
                                <i class="fas fa-calculator me-2"></i>Grade Calculator
                            </button>
                        </div>
                        <div class="col-md-6">
                            <button class="btn btn-outline-warning w-100" onclick="exportCourseData()">
                                <i class="fas fa-file-export me-2"></i>Export Data
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Upcoming Deadlines -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Upcoming Deadlines</h6>
                </div>
                <div class="card-body" style="max-height: 250px; overflow-y: auto;">
                    <?php if (!empty($upcoming_assignments)): ?>
                        <?php foreach ($upcoming_assignments as $upcoming): ?>
                            <div class="d-flex justify-content-between align-items-center mb-3 p-2 rounded" 
                                 style="background: rgba(var(--bs-primary-rgb), 0.05);">
                                <div>
                                    <div class="fw-bold small">
                                        <?php echo htmlspecialchars($upcoming['title']); ?>
                                    </div>
                                    <div class="text-muted small">
                                        Due: <?php echo date('M j, Y', strtotime($upcoming['due_date'])); ?>
                                    </div>
                                    <div class="small">
                                        <span class="badge bg-<?php echo $upcoming['days_until_due'] <= 3 ? 'danger' : 'warning'; ?>">
                                            <?php echo $upcoming['days_until_due']; ?> days left
                                        </span>
                                    </div>
                                </div>
                                <a href="assignment-detail.php?id=<?php echo $upcoming['id']; ?>" 
                                   class="btn btn-sm btn-primary">
                                    <i class="fas fa-arrow-right"></i>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                            <p class="text-muted">No upcoming deadlines</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Grade Summary -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-chart-pie me-2"></i>Grade Summary</h6>
                </div>
                <div class="card-body">
                    <?php if ($stats['graded'] > 0): ?>
                        <div class="text-center mb-3">
                            <div class="display-6 text-<?php echo $stats['avg_grade'] >= 90 ? 'success' : ($stats['avg_grade'] >= 70 ? 'warning' : 'danger'); ?>">
                                <?php echo number_format($stats['avg_grade'], 1); ?>%
                            </div>
                            <small class="text-muted">Current Average</small>
                        </div>
                        
                        <div class="progress mb-3" style="height: 10px;">
                            <div class="progress-bar bg-<?php echo $stats['avg_grade'] >= 90 ? 'success' : ($stats['avg_grade'] >= 70 ? 'warning' : 'danger'); ?>" 
                                 style="width: <?php echo $stats['avg_grade']; ?>%"></div>
                        </div>
                        
                        <div class="row text-center">
                            <div class="col-6">
                                <div class="h6 mb-0"><?php echo $stats['total_points_earned']; ?></div>
                                <small class="text-muted">Points Earned</small>
                            </div>
                            <div class="col-6">
                                <div class="h6 mb-0"><?php echo $stats['total_points_possible']; ?></div>
                                <small class="text-muted">Points Possible</small>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <i class="fas fa-chart-line fa-2x text-muted mb-2"></i>
                            <p class="text-muted">No grades available yet</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Attendance -->
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-calendar-check me-2"></i>Recent Attendance</h6>
                </div>
                <div class="card-body" style="max-height: 300px; overflow-y: auto;">
                    <?php if (!empty($attendance_records)): ?>
                        <?php foreach ($attendance_records as $record): ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <div class="fw-bold small">
                                        <?php echo date('M j', strtotime($record['session_date'])); ?>
                                    </div>
                                    <div class="text-muted small">
                                        <?php echo htmlspecialchars($record['topic'] ?: $record['session_type']); ?>
                                    </div>
                                </div>
                                <div>
                                    <?php
                                    $status_colors = [
                                        'present' => 'success',
                                        'late' => 'warning', 
                                        'absent' => 'danger'
                                    ];
                                    $status_color = $status_colors[$record['attendance_status']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?php echo $status_color; ?>">
                                        <?php echo ucfirst($record['attendance_status'] ?? 'unknown'); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <i class="fas fa-calendar-times fa-2x text-muted mb-2"></i>
                            <p class="text-muted">No attendance records</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Grade Calculator Modal -->
<div class="modal fade" id="gradeCalculatorModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-calculator me-2"></i>Grade Calculator
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="gradeCalculatorContent">
                    <div class="text-center py-4">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Loading grade calculator...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Grade Calculator
function showGradeCalculator() {
    const modal = new bootstrap.Modal(document.getElementById('gradeCalculatorModal'));
    modal.show();
    
    // Load grade calculator content
    setTimeout(() => {
        const content = document.getElementById('gradeCalculatorContent');
        content.innerHTML = `
            <div class="row">
                <div class="col-md-6">
                    <h6>Current Grades</h6>
                    <div class="mb-3">
                        <label class="form-label">Current Average</label>
                        <input type="number" class="form-control" value="<?php echo number_format($stats['avg_grade'], 1); ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Points Earned</label>
                        <input type="number" class="form-control" value="<?php echo $stats['total_points_earned']; ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Total Points Possible</label>
                        <input type="number" class="form-control" value="<?php echo $stats['total_points_possible']; ?>" readonly>
                    </div>
                </div>
                <div class="col-md-6">
                    <h6>What-If Calculator</h6>
                    <div class="mb-3">
                        <label class="form-label">Future Assignment Points</label>
                        <input type="number" id="futurePoints" class="form-control" placeholder="Enter points">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Assignment Total Points</label>
                        <input type="number" id="futureTotalPoints" class="form-control" placeholder="Enter total points">
                    </div>
                    <button class="btn btn-primary w-100" onclick="calculateWhatIf()">Calculate New Average</button>
                    <div id="whatIfResult" class="mt-3"></div>
                </div>
            </div>
        `;
    }, 500);
}

function calculateWhatIf() {
    const futurePoints = parseFloat(document.getElementById('futurePoints').value) || 0;
    const futureTotalPoints = parseFloat(document.getElementById('futureTotalPoints').value) || 0;
    const currentEarned = <?php echo $stats['total_points_earned']; ?>;
    const currentTotal = <?php echo $stats['total_points_possible']; ?>;
    
    if (futureTotalPoints > 0) {
        const newEarned = currentEarned + futurePoints;
        const newTotal = currentTotal + futureTotalPoints;
        const newAverage = (newEarned / newTotal) * 100;
        
        document.getElementById('whatIfResult').innerHTML = `
            <div class="alert alert-info">
                <strong>New Average: ${newAverage.toFixed(1)}%</strong><br>
                <small>With ${futurePoints}/${futureTotalPoints} points on next assignment</small>
            </div>
        `;
    }
}

// Export Course Data
function exportCourseData() {
    // Create CSV data
    const courseData = {
        courseName: '<?php echo addslashes($course['course_name']); ?>',
        courseCode: '<?php echo addslashes($course['course_code']); ?>',
        currentAverage: <?php echo $stats['avg_grade']; ?>,
        assignments: [
            <?php foreach ($assignments as $assignment): ?>
            {
                title: '<?php echo addslashes($assignment['title']); ?>',
                type: '<?php echo addslashes($assignment['type']); ?>',
                dueDate: '<?php echo $assignment['due_date']; ?>',
                totalPoints: <?php echo $assignment['total_points']; ?>,
                grade: <?php echo $assignment['grade'] ?: 'null'; ?>,
                status: '<?php echo addslashes($assignment['submission_status'] ?: 'pending'); ?>'
            },
            <?php endforeach; ?>
        ]
    };
    
    // Generate CSV
    let csv = 'Assignment,Type,Due Date,Total Points,Grade,Status\n';
    courseData.assignments.forEach(assignment => {
        csv += `"${assignment.title}","${assignment.type}","${assignment.dueDate}",${assignment.totalPoints},"${assignment.grade || 'N/A'}","${assignment.status}"\n`;
    });
    
    // Download CSV
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${courseData.courseCode}_grades.csv`;
    a.click();
    window.URL.revokeObjectURL(url);
    
    // Show success message
    Swal.fire({
        icon: 'success',
        title: 'Export Complete',
        text: 'Course data has been exported successfully!',
        timer: 2000,
        showConfirmButton: false
    });
}

// Auto-refresh for real-time updates
setInterval(() => {
    // Check for new assignments or grade updates
    fetch(`course-detail.php?id=<?php echo $course_id; ?>&ajax=1`)
        .then(response => response.json())
        .then(data => {
            if (data.hasUpdates) {
                // Show notification
                const toast = document.createElement('div');
                toast.className = 'toast position-fixed top-0 end-0 m-3';
                toast.innerHTML = `
                    <div class="toast-header">
                        <i class="fas fa-bell text-primary me-2"></i>
                        <strong class="me-auto">Course Update</strong>
                        <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
                    </div>
                    <div class="toast-body">
                        New updates available for this course. <a href="#" onclick="location.reload()">Refresh page</a>
                    </div>
                `;
                document.body.appendChild(toast);
                new bootstrap.Toast(toast).show();
            }
        })
        .catch(error => console.log('Update check failed:', error));
}, 60000); // Check every minute
</script>

<?php include '../includes/footer.php'; ?>