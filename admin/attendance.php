<?php
require_once '../config/config.php';
require_admin();

$page_title = 'Attendance Management';
$errors = [];
$success = '';

// Handle attendance actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'create_session') {
            $course_id = (int)$_POST['course_id'];
            $session_date = $_POST['session_date'];
            $session_type = sanitize_input($_POST['session_type']);
            $topic = sanitize_input($_POST['topic']);
            $notes = sanitize_input($_POST['notes']);
            
            // Validation
            if (empty($course_id) || empty($session_date)) {
                $errors[] = 'Course and session date are required.';
            }
            
            if (empty($errors)) {
                try {
                    $pdo->beginTransaction();
                    
                    // Create attendance session
                    $stmt = $pdo->prepare("INSERT INTO attendance_sessions (course_id, session_date, session_type, topic, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$course_id, $session_date, $session_type, $topic, $notes, $_SESSION['user_id']]);
                    $session_id = $pdo->lastInsertId();
                    
                    // Get all enrolled students for this course
                    $students_stmt = $pdo->prepare("
                        SELECT sp.user_id 
                        FROM course_enrollments ce 
                        JOIN student_profiles sp ON ce.student_id = sp.id 
                        WHERE ce.course_id = ? AND ce.status = 'enrolled'
                    ");
                    $students_stmt->execute([$course_id]);
                    $students = $students_stmt->fetchAll();
                    
                    // Create attendance records for all students (default absent)
                    $attendance_stmt = $pdo->prepare("INSERT INTO attendance_records (session_id, student_id, status) VALUES (?, ?, 'absent')");
                    foreach ($students as $student) {
                        $attendance_stmt->execute([$session_id, $student['user_id']]);
                    }
                    
                    $pdo->commit();
                    log_activity($_SESSION['user_id'], 'Attendance Session Created', 'Created session for course ID: ' . $course_id);
                    $success = 'Attendance session created successfully!';
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $errors[] = 'Failed to create attendance session. Please try again.';
                }
            }
        }
        
        if ($action === 'update_attendance') {
            $session_id = (int)$_POST['session_id'];
            $attendance_data = $_POST['attendance'] ?? [];
            
            try {
                $pdo->beginTransaction();
                
                foreach ($attendance_data as $student_id => $status) {
                    $stmt = $pdo->prepare("UPDATE attendance_records SET status = ?, marked_at = NOW() WHERE session_id = ? AND student_id = ?");
                    $stmt->execute([$status, $session_id, $student_id]);
                }
                
                $pdo->commit();
                log_activity($_SESSION['user_id'], 'Attendance Updated', 'Updated attendance for session ID: ' . $session_id);
                echo json_encode(['success' => true]);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Failed to update attendance']);
                exit;
            }
        }
    }
}

// Get attendance sessions with stats
$search = $_GET['search'] ?? '';
$course_filter = $_GET['course'] ?? '';
$date_filter = $_GET['date'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where_conditions = ['1=1'];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "asess.topic LIKE ?";
    $params[] = "%$search%";
}

if (!empty($course_filter)) {
    $where_conditions[] = "asess.course_id = ?";
    $params[] = $course_filter;
}

if (!empty($date_filter)) {
    $where_conditions[] = "DATE(asess.session_date) = ?";
    $params[] = $date_filter;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get sessions with attendance stats
$sql = "SELECT asess.*, c.course_code, c.course_name,
               COUNT(ar.id) as total_students,
               COUNT(CASE WHEN ar.status = 'present' THEN 1 END) as present_count,
               COUNT(CASE WHEN ar.status = 'late' THEN 1 END) as late_count,
               COUNT(CASE WHEN ar.status = 'absent' THEN 1 END) as absent_count
        FROM attendance_sessions asess 
        LEFT JOIN courses c ON asess.course_id = c.id
        LEFT JOIN attendance_records ar ON asess.id = ar.session_id
        $where_clause 
        GROUP BY asess.id 
        ORDER BY asess.session_date DESC 
        LIMIT $per_page OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sessions = $stmt->fetchAll();

// Get total count for pagination
$count_sql = "SELECT COUNT(DISTINCT asess.id) as total FROM attendance_sessions asess LEFT JOIN courses c ON asess.course_id = c.id $where_clause";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_sessions = $count_stmt->fetch()['total'];
$total_pages = ceil($total_sessions / $per_page);

// Get courses for filter and form
$course_stmt = $pdo->prepare("SELECT id, course_code, course_name FROM courses WHERE status = 'active' ORDER BY course_code");
$course_stmt->execute();
$courses = $course_stmt->fetchAll();

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">Attendance Management</h4>
            <p class="text-muted mb-0">Track and manage student attendance for courses</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary" onclick="generateReport()">
                <i class="fas fa-chart-bar me-2"></i>Attendance Report
            </button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createSessionModal">
                <i class="fas fa-plus me-2"></i>Create Session
            </button>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <h6><i class="fas fa-exclamation-triangle"></i> Please fix the following errors:</h6>
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Quick Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-calendar-check fa-2x text-primary mb-2"></i>
                    <h5 class="mb-1"><?php echo count($sessions); ?></h5>
                    <small class="text-muted">Total Sessions</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-user-check fa-2x text-success mb-2"></i>
                    <h5 class="mb-1">
                        <?php 
                        $total_present = array_sum(array_column($sessions, 'present_count'));
                        echo $total_present;
                        ?>
                    </h5>
                    <small class="text-muted">Present Today</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-user-clock fa-2x text-warning mb-2"></i>
                    <h5 class="mb-1">
                        <?php 
                        $total_late = array_sum(array_column($sessions, 'late_count'));
                        echo $total_late;
                        ?>
                    </h5>
                    <small class="text-muted">Late Today</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-user-times fa-2x text-danger mb-2"></i>
                    <h5 class="mb-1">
                        <?php 
                        $total_absent = array_sum(array_column($sessions, 'absent_count'));
                        echo $total_absent;
                        ?>
                    </h5>
                    <small class="text-muted">Absent Today</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Search Topic</label>
                    <input type="text" class="form-control" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search by topic...">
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
                    <label class="form-label">Date</label>
                    <input type="date" class="form-control" name="date" value="<?php echo htmlspecialchars($date_filter); ?>">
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

    <!-- Sessions Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Course</th>
                            <th>Topic</th>
                            <th>Type</th>
                            <th>Attendance Stats</th>
                            <th>Attendance Rate</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($sessions)): ?>
                            <?php foreach ($sessions as $session): ?>
                                <?php
                                $session_date = new DateTime($session['session_date']);
                                $attendance_rate = $session['total_students'] > 0 ? 
                                    round(($session['present_count'] + $session['late_count']) / $session['total_students'] * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <div>
                                            <strong><?php echo $session_date->format('M j, Y'); ?></strong>
                                            <br><small class="text-muted"><?php echo $session_date->format('g:i A'); ?></small>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-info">
                                            <?php echo htmlspecialchars($session['course_code']); ?>
                                        </span>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($session['course_name']); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($session['topic'] ?: 'No topic'); ?></strong>
                                        <?php if ($session['notes']): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars(substr($session['notes'], 0, 50)); ?>...</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?php echo ucfirst($session['session_type']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <span class="badge bg-success">
                                                <i class="fas fa-user-check"></i> <?php echo $session['present_count']; ?> Present
                                            </span>
                                            <span class="badge bg-warning">
                                                <i class="fas fa-user-clock"></i> <?php echo $session['late_count']; ?> Late
                                            </span>
                                            <span class="badge bg-danger">
                                                <i class="fas fa-user-times"></i> <?php echo $session['absent_count']; ?> Absent
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-success" style="width: <?php echo $attendance_rate; ?>%">
                                                <?php echo $attendance_rate; ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button class="btn btn-sm btn-outline-primary" 
                                                    onclick="markAttendance(<?php echo $session['id']; ?>)" title="Mark Attendance">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-info" 
                                                    onclick="viewAttendance(<?php echo $session['id']; ?>)" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger" 
                                                    onclick="deleteSession(<?php echo $session['id']; ?>)" title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4">
                                    <i class="fas fa-calendar-times fa-2x text-muted mb-2"></i>
                                    <p class="text-muted">No attendance sessions found</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&course=<?php echo urlencode($course_filter); ?>&date=<?php echo urlencode($date_filter); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create Session Modal -->
<div class="modal fade" id="createSessionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Attendance Session</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="create_session">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Course *</label>
                            <select class="form-control" name="course_id" required>
                                <option value="">Select Course</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?php echo $course['id']; ?>">
                                        <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Session Date & Time *</label>
                            <input type="datetime-local" class="form-control" name="session_date" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Session Type</label>
                            <select class="form-control" name="session_type">
                                <option value="lecture">Lecture</option>
                                <option value="lab">Lab</option>
                                <option value="tutorial">Tutorial</option>
                                <option value="seminar">Seminar</option>
                                <option value="exam">Exam</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Topic</label>
                            <input type="text" class="form-control" name="topic" placeholder="Session topic or subject">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" name="notes" rows="3" 
                                     placeholder="Additional notes about the session..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Session</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function markAttendance(sessionId) {
    window.location.href = `attendance-mark.php?session=${sessionId}`;
}

function viewAttendance(sessionId) {
    window.location.href = `attendance-details.php?session=${sessionId}`;
}

function deleteSession(sessionId) {
    if (confirm('Are you sure you want to delete this attendance session? This action cannot be undone.')) {
        // Add delete functionality here
        alert('Delete functionality will be implemented');
    }
}

function generateReport() {
    window.location.href = 'attendance-report.php';
}

// Set default date/time to current
document.addEventListener('DOMContentLoaded', function() {
    const sessionDateInput = document.querySelector('input[name="session_date"]');
    if (sessionDateInput) {
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        sessionDateInput.value = now.toISOString().slice(0, 16);
    }
});
</script>

<?php include '../includes/footer.php'; ?>