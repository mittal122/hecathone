<?php
require_once '../config/config.php';
require_student();

$page_title = 'My Courses';

// Get current student's profile
$stmt = $pdo->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student_profile = $stmt->fetch();

if (!$student_profile) {
    header('Location: ' . BASE_URL . 'student/profile.php');
    exit;
}

// Get enrolled courses with assignment stats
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
$stmt->execute([$_SESSION['user_id'], $student_profile['id']]);
$courses = $stmt->fetchAll();

// Get recent assignments across all courses
$recent_assignments_sql = "SELECT a.*, c.course_code, c.course_name,
                                  asub.status as submission_status, asub.submitted_at, asub.grade,
                                  CASE WHEN a.due_date < NOW() THEN 1 ELSE 0 END as is_overdue
                           FROM assignments a
                           JOIN courses c ON a.course_id = c.id
                           JOIN course_enrollments ce ON c.id = ce.course_id
                           LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
                           WHERE ce.student_id = ? AND ce.status = 'enrolled'
                           ORDER BY a.due_date ASC
                           LIMIT 10";

$recent_stmt = $pdo->prepare($recent_assignments_sql);
$recent_stmt->execute([$_SESSION['user_id'], $student_profile['id']]);
$recent_assignments = $recent_stmt->fetchAll();

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">My Courses</h4>
            <p class="text-muted mb-0">View your enrolled courses and assignments</p>
        </div>
        <div class="d-flex gap-2">
            <a href="course-catalog.php" class="btn btn-outline-success">
                <i class="fas fa-plus me-2"></i>Browse Courses
            </a>
            <a href="assignments.php" class="btn btn-outline-primary">
                <i class="fas fa-tasks me-2"></i>All Assignments
            </a>
            <a href="schedule.php" class="btn btn-outline-info">
                <i class="fas fa-calendar me-2"></i>Schedule
            </a>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-book fa-2x text-primary mb-2"></i>
                    <h5 class="mb-1"><?php echo count($courses); ?></h5>
                    <small class="text-muted">Enrolled Courses</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-clipboard-list fa-2x text-warning mb-2"></i>
                    <h5 class="mb-1">
                        <?php 
                        $total_assignments = array_sum(array_column($courses, 'total_assignments'));
                        echo $total_assignments;
                        ?>
                    </h5>
                    <small class="text-muted">Total Assignments</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                    <h5 class="mb-1">
                        <?php 
                        $submitted_assignments = array_sum(array_column($courses, 'submitted_assignments'));
                        echo $submitted_assignments;
                        ?>
                    </h5>
                    <small class="text-muted">Submitted</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center">
                    <i class="fas fa-chart-line fa-2x text-info mb-2"></i>
                    <h5 class="mb-1">
                        <?php 
                        $grades = array_filter(array_column($courses, 'avg_grade'));
                        $overall_avg = !empty($grades) ? array_sum($grades) / count($grades) : 0;
                        echo number_format($overall_avg, 1) . '%';
                        ?>
                    </h5>
                    <small class="text-muted">Average Grade</small>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Enrolled Courses -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-graduation-cap me-2"></i>Enrolled Courses</h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($courses)): ?>
                        <div class="row g-3">
                            <?php foreach ($courses as $course): ?>
                                <?php
                                $completion_rate = $course['total_assignments'] > 0 ? 
                                    ($course['submitted_assignments'] / $course['total_assignments']) * 100 : 0;
                                ?>
                                <div class="col-md-6">
                                    <div class="card h-100 border-0" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-3">
                                                <div>
                                                    <h6 class="card-title text-white"><?php echo htmlspecialchars($course['course_code']); ?></h6>
                                                    <p class="card-text text-white-50 small mb-0">
                                                        <?php echo htmlspecialchars($course['course_name']); ?>
                                                    </p>
                                                </div>
                                                <span class="badge bg-light text-dark"><?php echo $course['credits']; ?> Credits</span>
                                            </div>
                                            
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="text-center">
                                                        <div class="h5 text-white mb-0"><?php echo $course['submitted_assignments']; ?>/<?php echo $course['total_assignments']; ?></div>
                                                        <small class="text-white-50">Assignments</small>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-center">
                                                        <div class="h5 text-white mb-0">
                                                            <?php echo $course['avg_grade'] ? number_format($course['avg_grade'], 1) . '%' : 'N/A'; ?>
                                                        </div>
                                                        <small class="text-white-50">Grade</small>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="progress mb-3" style="height: 8px;">
                                                <div class="progress-bar bg-light" style="width: <?php echo $completion_rate; ?>%"></div>
                                            </div>
                                            
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-white-50">
                                                    Enrolled: <?php echo date('M j, Y', strtotime($course['enrollment_date'])); ?>
                                                </small>
                                                <a href="course-detail.php?id=<?php echo $course['id']; ?>" 
                                                   class="btn btn-light btn-sm">
                                                    <i class="fas fa-eye me-1"></i>View Course
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-book-open fa-2x text-muted mb-3"></i>
                            <h6 class="text-muted">No courses enrolled</h6>
                            <p class="text-muted mb-3">You haven't enrolled in any courses yet.</p>
                            <a href="course-catalog.php" class="btn btn-primary">Browse Courses</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Assignments -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-tasks me-2"></i>Recent Assignments</h6>
                </div>
                <div class="card-body" style="max-height: 600px; overflow-y: auto;">
                    <?php if (!empty($recent_assignments)): ?>
                        <?php foreach ($recent_assignments as $assignment): ?>
                            <?php
                            $due_date = new DateTime($assignment['due_date']);
                            $now = new DateTime();
                            $is_overdue = $due_date < $now;
                            $days_until_due = $now->diff($due_date)->days;
                            ?>
                            <div class="border-bottom pb-3 mb-3">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($assignment['title']); ?></h6>
                                        <small class="text-muted">
                                            <span class="badge bg-info"><?php echo htmlspecialchars($assignment['course_code']); ?></span>
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <?php if ($assignment['submission_status'] === 'graded'): ?>
                                            <span class="badge bg-success">Graded</span>
                                            <br><small class="text-success"><?php echo $assignment['grade']; ?> pts</small>
                                        <?php elseif ($assignment['submission_status'] === 'submitted'): ?>
                                            <span class="badge bg-warning">Submitted</span>
                                        <?php elseif ($is_overdue): ?>
                                            <span class="badge bg-danger">Overdue</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Pending</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-between align-items-center">
                                    <small class="text-<?php echo $is_overdue ? 'danger' : 'muted'; ?>">
                                        Due: <?php echo $due_date->format('M j, g:i A'); ?>
                                        <?php if (!$is_overdue && $days_until_due <= 3): ?>
                                            <i class="fas fa-exclamation-triangle text-warning ms-1"></i>
                                        <?php endif; ?>
                                    </small>
                                    <a href="assignment-detail.php?id=<?php echo $assignment['id']; ?>" 
                                       class="btn btn-sm btn-outline-primary">View</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-clipboard fa-2x text-muted mb-2"></i>
                            <p class="text-muted">No assignments found</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Export course grades functionality
function exportCourseGrades(courseId) {
    // Show loading
    Swal.fire({
        title: 'Exporting Grades...',
        text: 'Please wait while we prepare your grade data.',
        allowOutsideClick: false,
        showConfirmButton: false,
        willOpen: () => {
            Swal.showLoading();
        }
    });
    
    // Fetch course data and create export
    fetch(`course-detail.php?id=${courseId}&export=grades`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Create CSV content
                let csv = 'Assignment,Type,Due Date,Total Points,Grade,Percentage,Status\n';
                data.assignments.forEach(assignment => {
                    const percentage = assignment.grade && assignment.total_points > 0 
                        ? ((assignment.grade / assignment.total_points) * 100).toFixed(1) 
                        : 'N/A';
                    csv += `"${assignment.title}","${assignment.type}","${assignment.due_date}",${assignment.total_points},"${assignment.grade || 'N/A'}","${percentage}%","${assignment.status}"\n`;
                });
                
                // Create and download file
                const blob = new Blob([csv], { type: 'text/csv' });
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `${data.course_code}_grades.csv`;
                a.click();
                window.URL.revokeObjectURL(url);
                
                Swal.fire({
                    icon: 'success',
                    title: 'Export Complete!',
                    text: 'Your grade data has been downloaded.',
                    timer: 2000,
                    showConfirmButton: false
                });
            } else {
                throw new Error(data.message || 'Export failed');
            }
        })
        .catch(error => {
            Swal.fire({
                icon: 'error',
                title: 'Export Failed',
                text: 'Unable to export grade data. Please try again.',
            });
        });
}

// Add quick stats refresh functionality
function refreshCourseStats() {
    location.reload();
}

// Auto-refresh course data every 5 minutes
setInterval(refreshCourseStats, 300000);
</script>

<?php include '../includes/footer.php'; ?>