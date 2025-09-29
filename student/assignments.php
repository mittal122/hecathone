<?php
require_once '../config/config.php';
require_student();

$page_title = 'My Assignments';

// Get current student's profile
$stmt = $pdo->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student_profile = $stmt->fetch();

if (!$student_profile) {
    header('Location: ' . BASE_URL . 'student/profile.php');
    exit;
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$course_filter = $_GET['course'] ?? '';
$search = $_GET['search'] ?? '';

// Build query conditions
$where_conditions = ['ce.student_id = ?', 'ce.status = "enrolled"'];
$params = [$student_profile['id']];

if (!empty($course_filter)) {
    $where_conditions[] = "c.id = ?";
    $params[] = $course_filter;
}

if (!empty($search)) {
    $where_conditions[] = "a.title LIKE ?";
    $params[] = "%$search%";
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get assignments with submission status
$sql = "SELECT a.*, c.course_code, c.course_name,
               asub.status as submission_status, asub.submitted_at, asub.grade, 
               asub.feedback, asub.graded_at,
               CASE WHEN a.due_date < NOW() THEN 1 ELSE 0 END as is_overdue,
               TIMESTAMPDIFF(DAY, NOW(), a.due_date) as days_until_due
        FROM assignments a
        JOIN courses c ON a.course_id = c.id
        JOIN course_enrollments ce ON c.id = ce.course_id
        LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
        $where_clause";

// Add status filter
if ($status_filter === 'pending') {
    $sql .= " AND (asub.status IS NULL OR asub.status = 'draft')";
} elseif ($status_filter === 'submitted') {
    $sql .= " AND asub.status = 'submitted'";
} elseif ($status_filter === 'graded') {
    $sql .= " AND asub.status = 'graded'";
} elseif ($status_filter === 'overdue') {
    $sql .= " AND a.due_date < NOW() AND (asub.status IS NULL OR asub.status = 'draft')";
}

$sql .= " ORDER BY a.due_date ASC";

$params_with_user = array_merge([$_SESSION['user_id']], $params);
$stmt = $pdo->prepare($sql);
$stmt->execute($params_with_user);
$assignments = $stmt->fetchAll();

// Get courses for filter
$course_stmt = $pdo->prepare("
    SELECT DISTINCT c.id, c.course_code, c.course_name 
    FROM courses c 
    JOIN course_enrollments ce ON c.id = ce.course_id 
    WHERE ce.student_id = ? AND ce.status = 'enrolled' 
    ORDER BY c.course_code
");
$course_stmt->execute([$student_profile['id']]);
$courses = $course_stmt->fetchAll();

// Calculate assignment statistics
$stats = [
    'total' => count($assignments),
    'pending' => 0,
    'submitted' => 0,
    'graded' => 0,
    'overdue' => 0
];

foreach ($assignments as $assignment) {
    if ($assignment['is_overdue'] && (!$assignment['submission_status'] || $assignment['submission_status'] === 'draft')) {
        $stats['overdue']++;
    } elseif ($assignment['submission_status'] === 'graded') {
        $stats['graded']++;
    } elseif ($assignment['submission_status'] === 'submitted') {
        $stats['submitted']++;
    } else {
        $stats['pending']++;
    }
}

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">My Assignments</h4>
            <p class="text-muted mb-0">View and manage your course assignments</p>
        </div>
        <a href="courses.php" class="btn btn-outline-primary">
            <i class="fas fa-arrow-left me-2"></i>Back to Courses
        </a>
    </div>

    <!-- Assignment Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-clipboard-list fa-2x text-primary mb-2"></i>
                    <h5 class="mb-1"><?php echo $stats['total']; ?></h5>
                    <small class="text-muted">Total Assignments</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                    <h5 class="mb-1"><?php echo $stats['pending']; ?></h5>
                    <small class="text-muted">Pending</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                    <h5 class="mb-1"><?php echo $stats['submitted']; ?></h5>
                    <small class="text-muted">Submitted</small>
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

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Search Assignments</label>
                    <input type="text" class="form-control" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search by title...">
                </div>
                <div class="col-md-3">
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
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select class="form-control" name="status">
                        <option value="">All Status</option>
                        <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="submitted" <?php echo $status_filter === 'submitted' ? 'selected' : ''; ?>>Submitted</option>
                        <option value="graded" <?php echo $status_filter === 'graded' ? 'selected' : ''; ?>>Graded</option>
                        <option value="overdue" <?php echo $status_filter === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="fas fa-search"></i> Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Assignments List -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <?php if (!empty($assignments)): ?>
                <div class="row g-3">
                    <?php foreach ($assignments as $assignment): ?>
                        <?php
                        $due_date = new DateTime($assignment['due_date']);
                        $now = new DateTime();
                        $is_urgent = $assignment['days_until_due'] <= 2 && $assignment['days_until_due'] >= 0;
                        
                        // Determine status badge
                        if ($assignment['submission_status'] === 'graded') {
                            $status_badge = 'success';
                            $status_text = 'Graded';
                            $status_icon = 'fas fa-check-circle';
                        } elseif ($assignment['submission_status'] === 'submitted') {
                            $status_badge = 'info';
                            $status_text = 'Submitted';
                            $status_icon = 'fas fa-clock';
                        } elseif ($assignment['is_overdue']) {
                            $status_badge = 'danger';
                            $status_text = 'Overdue';
                            $status_icon = 'fas fa-exclamation-triangle';
                        } else {
                            $status_badge = 'warning';
                            $status_text = 'Pending';
                            $status_icon = 'fas fa-hourglass-half';
                        }
                        ?>
                        <div class="col-lg-6">
                            <div class="card h-100 <?php echo $is_urgent ? 'border-warning' : ''; ?>">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div class="flex-grow-1">
                                            <h6 class="card-title mb-1"><?php echo htmlspecialchars($assignment['title']); ?></h6>
                                            <p class="card-text text-muted small mb-2">
                                                <span class="badge bg-info"><?php echo htmlspecialchars($assignment['course_code']); ?></span>
                                                <span class="badge bg-secondary ms-1"><?php echo ucfirst($assignment['type']); ?></span>
                                            </p>
                                        </div>
                                        <span class="badge bg-<?php echo $status_badge; ?>">
                                            <i class="<?php echo $status_icon; ?> me-1"></i><?php echo $status_text; ?>
                                        </span>
                                    </div>

                                    <div class="mb-3">
                                        <small class="text-muted">Due: </small>
                                        <span class="<?php echo $assignment['is_overdue'] ? 'text-danger' : ($is_urgent ? 'text-warning' : ''); ?>">
                                            <?php echo $due_date->format('M j, Y g:i A'); ?>
                                            <?php if ($is_urgent): ?>
                                                <i class="fas fa-exclamation-triangle text-warning ms-1" title="Due soon!"></i>
                                            <?php endif; ?>
                                        </span>
                                    </div>

                                    <div class="mb-3">
                                        <small class="text-muted">Points: </small>
                                        <strong><?php echo $assignment['total_points']; ?></strong>
                                        <?php if ($assignment['submission_status'] === 'graded'): ?>
                                            <span class="text-success ms-2">
                                                Earned: <?php echo $assignment['grade']; ?> 
                                                (<?php echo number_format(($assignment['grade'] / $assignment['total_points']) * 100, 1); ?>%)
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($assignment['description']): ?>
                                        <p class="card-text small text-muted mb-3">
                                            <?php echo htmlspecialchars(substr($assignment['description'], 0, 100)); ?>
                                            <?php if (strlen($assignment['description']) > 100): ?>...<?php endif; ?>
                                        </p>
                                    <?php endif; ?>

                                    <div class="d-flex justify-content-between align-items-center">
                                        <?php if ($assignment['submission_status'] === 'submitted'): ?>
                                            <small class="text-muted">
                                                Submitted: <?php echo date('M j, g:i A', strtotime($assignment['submitted_at'])); ?>
                                            </small>
                                        <?php elseif ($assignment['submission_status'] === 'graded'): ?>
                                            <small class="text-success">
                                                Graded: <?php echo date('M j, g:i A', strtotime($assignment['graded_at'])); ?>
                                            </small>
                                        <?php else: ?>
                                            <small class="text-muted">Not submitted</small>
                                        <?php endif; ?>
                                        
                                        <a href="assignment-detail.php?id=<?php echo $assignment['id']; ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <?php echo $assignment['submission_status'] === 'graded' ? 'View Grade' : 'View Details'; ?>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">No assignments found</h5>
                    <p class="text-muted">No assignments match your current filters.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>