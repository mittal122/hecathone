<?php
require_once '../config/config.php';
require_student();

$page_title = 'My Schedule';

// Get current student's profile
$stmt = $pdo->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student_profile = $stmt->fetch();

if (!$student_profile) {
    header('Location: ' . BASE_URL . 'student/profile.php');
    exit;
}

// Get current week dates
$current_date = new DateTime();
$week_start = clone $current_date;
$week_start->modify('monday this week');

// Get week offset from URL parameter
$week_offset = (int)($_GET['week'] ?? 0);
if ($week_offset !== 0) {
    $week_start->modify(($week_offset > 0 ? '+' : '') . $week_offset . ' weeks');
}

$week_end = clone $week_start;
$week_end->modify('+6 days');

// Get enrolled courses
$courses_sql = "SELECT c.*, ce.enrollment_date
                FROM course_enrollments ce
                JOIN courses c ON ce.course_id = c.id
                WHERE ce.student_id = ? AND ce.status = 'enrolled'
                ORDER BY c.course_code";

$courses_stmt = $pdo->prepare($courses_sql);
$courses_stmt->execute([$student_profile['id']]);
$courses = $courses_stmt->fetchAll();

// Get attendance sessions for the week
$sessions_sql = "SELECT ats.*, c.course_code, c.course_name,
                        ar.status as my_attendance
                 FROM attendance_sessions ats
                 JOIN courses c ON ats.course_id = c.id
                 JOIN course_enrollments ce ON c.id = ce.course_id
                 LEFT JOIN attendance_records ar ON ats.id = ar.session_id AND ar.student_id = ?
                 WHERE ce.student_id = ? AND ce.status = 'enrolled'
                 AND DATE(ats.session_date) BETWEEN ? AND ?
                 ORDER BY ats.session_date";

$sessions_stmt = $pdo->prepare($sessions_sql);
$sessions_stmt->execute([$_SESSION['user_id'], $student_profile['id'], $week_start->format('Y-m-d'), $week_end->format('Y-m-d')]);
$sessions = $sessions_stmt->fetchAll();

// Get assignments due this week
$assignments_sql = "SELECT a.*, c.course_code, c.course_name,
                           asub.status as submission_status, asub.submitted_at,
                           CASE WHEN a.due_date < NOW() THEN 1 ELSE 0 END as is_overdue
                    FROM assignments a
                    JOIN courses c ON a.course_id = c.id
                    JOIN course_enrollments ce ON c.id = ce.course_id
                    LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
                    WHERE ce.student_id = ? AND ce.status = 'enrolled'
                    AND DATE(a.due_date) BETWEEN ? AND ?
                    ORDER BY a.due_date";

$assignments_stmt = $pdo->prepare($assignments_sql);
$assignments_stmt->execute([$_SESSION['user_id'], $student_profile['id'], $week_start->format('Y-m-d'), $week_end->format('Y-m-d')]);
$assignments = $assignments_stmt->fetchAll();

// Organize events by day
$week_schedule = [];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

for ($i = 0; $i < 7; $i++) {
    $day_date = clone $week_start;
    $day_date->modify("+$i days");
    $day_key = $day_date->format('Y-m-d');
    
    $week_schedule[$day_key] = [
        'date' => $day_date,
        'day_name' => $days[$i],
        'sessions' => [],
        'assignments' => []
    ];
}

// Add sessions to schedule
foreach ($sessions as $session) {
    $session_date = (new DateTime($session['session_date']))->format('Y-m-d');
    if (isset($week_schedule[$session_date])) {
        $week_schedule[$session_date]['sessions'][] = $session;
    }
}

// Add assignments to schedule
foreach ($assignments as $assignment) {
    $assignment_date = (new DateTime($assignment['due_date']))->format('Y-m-d');
    if (isset($week_schedule[$assignment_date])) {
        $week_schedule[$assignment_date]['assignments'][] = $assignment;
    }
}

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">My Schedule</h4>
            <p class="text-muted mb-0">
                Week of <?php echo $week_start->format('M j, Y'); ?> - <?php echo $week_end->format('M j, Y'); ?>
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="courses.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left me-2"></i>My Courses
            </a>
            <a href="?week=0" class="btn btn-outline-info">
                <i class="fas fa-calendar-day me-2"></i>This Week
            </a>
        </div>
    </div>

    <!-- Week Navigation -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center">
                <a href="?week=<?php echo $week_offset - 1; ?>" class="btn btn-outline-primary">
                    <i class="fas fa-chevron-left me-2"></i>Previous Week
                </a>
                
                <div class="text-center">
                    <h6 class="mb-0"><?php echo $week_start->format('F j, Y'); ?> - <?php echo $week_end->format('F j, Y'); ?></h6>
                    <small class="text-muted">
                        <?php if ($week_offset === 0): ?>
                            Current Week
                        <?php elseif ($week_offset > 0): ?>
                            <?php echo $week_offset; ?> week<?php echo $week_offset > 1 ? 's' : ''; ?> ahead
                        <?php else: ?>
                            <?php echo abs($week_offset); ?> week<?php echo abs($week_offset) > 1 ? 's' : ''; ?> ago
                        <?php endif; ?>
                    </small>
                </div>
                
                <a href="?week=<?php echo $week_offset + 1; ?>" class="btn btn-outline-primary">
                    Next Week<i class="fas fa-chevron-right ms-2"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- Weekly Schedule Grid -->
    <div class="row g-3 mb-4">
        <?php foreach ($week_schedule as $day_schedule): ?>
            <?php
            $is_today = $day_schedule['date']->format('Y-m-d') === (new DateTime())->format('Y-m-d');
            $is_weekend = in_array($day_schedule['day_name'], ['Saturday', 'Sunday']);
            ?>
            <div class="col-lg-12">
                <div class="card border-0 shadow-sm <?php echo $is_today ? 'border-primary' : ''; ?>">
                    <div class="card-header <?php echo $is_today ? 'bg-primary text-white' : ($is_weekend ? 'bg-light' : ''); ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6 class="mb-0">
                                <?php echo $day_schedule['day_name']; ?>
                                <?php if ($is_today): ?>
                                    <span class="badge bg-light text-primary ms-2">Today</span>
                                <?php endif; ?>
                            </h6>
                            <small class="<?php echo $is_today ? 'text-white-50' : 'text-muted'; ?>">
                                <?php echo $day_schedule['date']->format('M j, Y'); ?>
                            </small>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($day_schedule['sessions']) && empty($day_schedule['assignments'])): ?>
                            <div class="text-center py-3 text-muted">
                                <i class="fas fa-calendar-times fa-2x mb-2"></i>
                                <p class="mb-0">No scheduled events</p>
                            </div>
                        <?php else: ?>
                            <!-- Sessions -->
                            <?php if (!empty($day_schedule['sessions'])): ?>
                                <div class="mb-3">
                                    <h6 class="text-primary"><i class="fas fa-chalkboard-teacher me-2"></i>Classes</h6>
                                    <?php foreach ($day_schedule['sessions'] as $session): ?>
                                        <?php
                                        $session_time = new DateTime($session['session_date']);
                                        $attendance_color = [
                                            'present' => 'success',
                                            'late' => 'warning',
                                            'absent' => 'danger'
                                        ][$session['my_attendance']] ?? 'secondary';
                                        ?>
                                        <div class="border rounded p-3 mb-2 bg-light">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h6 class="mb-1">
                                                        <?php echo htmlspecialchars($session['course_code']); ?> - 
                                                        <?php echo htmlspecialchars($session['course_name']); ?>
                                                    </h6>
                                                    <p class="mb-2 text-muted">
                                                        <i class="fas fa-clock me-1"></i>
                                                        <?php echo $session_time->format('g:i A'); ?>
                                                        <span class="ms-2">
                                                            <i class="fas fa-tag me-1"></i>
                                                            <?php echo ucfirst($session['session_type']); ?>
                                                        </span>
                                                    </p>
                                                    <?php if ($session['topic']): ?>
                                                        <p class="mb-0 small text-muted">
                                                            <strong>Topic:</strong> <?php echo htmlspecialchars($session['topic']); ?>
                                                        </p>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-end">
                                                    <?php if ($session['my_attendance']): ?>
                                                        <span class="badge bg-<?php echo $attendance_color; ?>">
                                                            <?php echo ucfirst($session['my_attendance']); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Not marked</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Assignments -->
                            <?php if (!empty($day_schedule['assignments'])): ?>
                                <div>
                                    <h6 class="text-warning"><i class="fas fa-tasks me-2"></i>Assignments Due</h6>
                                    <?php foreach ($day_schedule['assignments'] as $assignment): ?>
                                        <?php
                                        $due_time = new DateTime($assignment['due_date']);
                                        $status_color = [
                                            'graded' => 'success',
                                            'submitted' => 'info',
                                        ][$assignment['submission_status']] ?? ($assignment['is_overdue'] ? 'danger' : 'warning');
                                        
                                        $status_text = [
                                            'graded' => 'Graded',
                                            'submitted' => 'Submitted',
                                        ][$assignment['submission_status']] ?? ($assignment['is_overdue'] ? 'Overdue' : 'Pending');
                                        ?>
                                        <div class="border rounded p-3 mb-2 <?php echo $assignment['is_overdue'] ? 'border-danger bg-danger bg-opacity-10' : 'bg-light'; ?>">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($assignment['title']); ?></h6>
                                                    <p class="mb-2 text-muted">
                                                        <span class="badge bg-info"><?php echo htmlspecialchars($assignment['course_code']); ?></span>
                                                        <span class="ms-2">
                                                            <i class="fas fa-clock me-1"></i>
                                                            Due <?php echo $due_time->format('g:i A'); ?>
                                                        </span>
                                                        <span class="ms-2">
                                                            <i class="fas fa-star me-1"></i>
                                                            <?php echo $assignment['total_points']; ?> pts
                                                        </span>
                                                    </p>
                                                    <p class="mb-0 small">
                                                        <span class="badge bg-secondary"><?php echo ucfirst($assignment['type']); ?></span>
                                                    </p>
                                                </div>
                                                <div class="text-end">
                                                    <span class="badge bg-<?php echo $status_color; ?> mb-2">
                                                        <?php echo $status_text; ?>
                                                    </span>
                                                    <br>
                                                    <a href="assignment-detail.php?id=<?php echo $assignment['id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary">View</a>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Quick Stats -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-chart-pie me-2"></i>This Week Summary</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-3">
                            <div class="h4 text-primary"><?php echo count($sessions); ?></div>
                            <small class="text-muted">Classes Scheduled</small>
                        </div>
                        <div class="col-md-3">
                            <div class="h4 text-warning"><?php echo count($assignments); ?></div>
                            <small class="text-muted">Assignments Due</small>
                        </div>
                        <div class="col-md-3">
                            <div class="h4 text-success">
                                <?php echo count(array_filter($assignments, function($a) { return $a['submission_status'] === 'submitted' || $a['submission_status'] === 'graded'; })); ?>
                            </div>
                            <small class="text-muted">Submitted</small>
                        </div>
                        <div class="col-md-3">
                            <div class="h4 text-info"><?php echo count($courses); ?></div>
                            <small class="text-muted">Enrolled Courses</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>