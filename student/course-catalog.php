<?php
require_once '../config/config.php';
require_student();

$page_title = 'Course Catalog';

// Get current student's profile
$stmt = $pdo->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student_profile = $stmt->fetch();

if (!$student_profile) {
    header('Location: ' . BASE_URL . 'student/profile.php');
    exit;
}

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';
$semester_filter = $_GET['semester'] ?? '';

// Build query conditions
$where_conditions = ['c.status = "active"'];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(c.course_code LIKE ? OR c.course_name LIKE ? OR c.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($department_filter)) {
    $where_conditions[] = "c.department = ?";
    $params[] = $department_filter;
}

if (!empty($semester_filter)) {
    $where_conditions[] = "c.semester = ?";
    $params[] = $semester_filter;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get available courses with enrollment info
$sql = "SELECT c.*,
               COUNT(ce.id) as current_enrollments,
               MAX(CASE WHEN ce.student_id = ? THEN ce.status END) as my_enrollment_status
        FROM courses c
        LEFT JOIN course_enrollments ce ON c.id = ce.course_id
        $where_clause
        GROUP BY c.id
        ORDER BY c.course_code";

$params_with_student = array_merge([$student_profile['id']], $params);
$stmt = $pdo->prepare($sql);
$stmt->execute($params_with_student);
$courses = $stmt->fetchAll();

// Get departments for filter
$dept_stmt = $pdo->prepare("SELECT DISTINCT department FROM courses WHERE department IS NOT NULL AND status = 'active' ORDER BY department");
$dept_stmt->execute();
$departments = $dept_stmt->fetchAll();

// Get semesters for filter
$semester_stmt = $pdo->prepare("SELECT DISTINCT semester FROM courses WHERE semester IS NOT NULL AND status = 'active' ORDER BY semester");
$semester_stmt->execute();
$semesters = $semester_stmt->fetchAll();

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">Course Catalog</h4>
            <p class="text-muted mb-0">Browse and discover available courses</p>
        </div>
        <a href="courses.php" class="btn btn-outline-primary">
            <i class="fas fa-arrow-left me-2"></i>My Courses
        </a>
    </div>

    <!-- Search and Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Search Courses</label>
                    <input type="text" class="form-control" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search by code, name, or description...">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Department</label>
                    <select class="form-control" name="department">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['department']); ?>" 
                                    <?php echo $department_filter === $dept['department'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['department']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Semester</label>
                    <select class="form-control" name="semester">
                        <option value="">All Semesters</option>
                        <?php foreach ($semesters as $sem): ?>
                            <option value="<?php echo htmlspecialchars($sem['semester']); ?>" 
                                    <?php echo $semester_filter === $sem['semester'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sem['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Search
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Course Grid -->
    <div class="row g-4">
        <?php if (!empty($courses)): ?>
            <?php foreach ($courses as $course): ?>
                <?php
                $enrollment_percentage = $course['max_students'] > 0 ? 
                    ($course['current_enrollments'] / $course['max_students']) * 100 : 0;
                $is_full = $course['current_enrollments'] >= $course['max_students'];
                $is_enrolled = $course['my_enrollment_status'] === 'enrolled';
                ?>
                <div class="col-lg-4 col-md-6">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-3">
                                <div>
                                    <h5 class="card-title mb-1"><?php echo htmlspecialchars($course['course_code']); ?></h5>
                                    <h6 class="card-subtitle text-muted"><?php echo htmlspecialchars($course['course_name']); ?></h6>
                                </div>
                                <div class="text-end">
                                    <?php if ($is_enrolled): ?>
                                        <span class="badge bg-success">Enrolled</span>
                                    <?php elseif ($is_full): ?>
                                        <span class="badge bg-danger">Full</span>
                                    <?php else: ?>
                                        <span class="badge bg-info">Available</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="row mb-3 text-center">
                                <div class="col-4">
                                    <div class="h6 mb-0"><?php echo $course['credits']; ?></div>
                                    <small class="text-muted">Credits</small>
                                </div>
                                <div class="col-4">
                                    <div class="h6 mb-0"><?php echo $course['current_enrollments']; ?>/<?php echo $course['max_students']; ?></div>
                                    <small class="text-muted">Enrolled</small>
                                </div>
                                <div class="col-4">
                                    <div class="h6 mb-0"><?php echo htmlspecialchars($course['semester']); ?></div>
                                    <small class="text-muted">Semester</small>
                                </div>
                            </div>

                            <!-- Enrollment Progress Bar -->
                            <div class="progress mb-3" style="height: 8px;">
                                <div class="progress-bar bg-<?php echo $enrollment_percentage >= 80 ? 'danger' : ($enrollment_percentage >= 60 ? 'warning' : 'info'); ?>" 
                                     style="width: <?php echo $enrollment_percentage; ?>%"></div>
                            </div>

                            <div class="mb-3">
                                <?php if ($course['department']): ?>
                                    <span class="badge bg-light text-dark me-2">
                                        <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($course['department']); ?>
                                    </span>
                                <?php endif; ?>
                                <span class="badge bg-light text-dark">
                                    <i class="fas fa-calendar me-1"></i><?php echo htmlspecialchars($course['academic_year']); ?>
                                </span>
                            </div>

                            <?php if ($course['description']): ?>
                                <p class="card-text text-muted small">
                                    <?php echo htmlspecialchars(substr($course['description'], 0, 120)); ?>
                                    <?php if (strlen($course['description']) > 120): ?>...<?php endif; ?>
                                </p>
                            <?php endif; ?>

                            <div class="d-flex justify-content-between align-items-center mt-auto">
                                <small class="text-muted">
                                    Added: <?php echo date('M j, Y', strtotime($course['created_at'])); ?>
                                </small>
                                <div>
                                    <?php if ($is_enrolled): ?>
                                        <a href="course-detail.php?id=<?php echo $course['id']; ?>" 
                                           class="btn btn-sm btn-success me-1">
                                            <i class="fas fa-eye me-1"></i>View Course
                                        </a>
                                        <button class="btn btn-sm btn-outline-danger" 
                                                onclick="unenrollFromCourse(<?php echo $course['id']; ?>)">
                                            <i class="fas fa-times me-1"></i>Unenroll
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-primary me-1" 
                                                onclick="viewCourseDetails(<?php echo $course['id']; ?>)">
                                            <i class="fas fa-info-circle me-1"></i>Details
                                        </button>
                                        <?php if (!$is_full): ?>
                                            <button class="btn btn-sm btn-primary" 
                                                    onclick="enrollInCourse(<?php echo $course['id']; ?>)">
                                                <i class="fas fa-plus me-1"></i>Enroll
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-secondary" disabled>
                                                <i class="fas fa-ban me-1"></i>Full
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="text-center py-5">
                    <i class="fas fa-search fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">No courses found</h5>
                    <p class="text-muted">Try adjusting your search criteria or filters.</p>
                    <a href="course-catalog.php" class="btn btn-outline-primary">
                        <i class="fas fa-refresh me-2"></i>View All Courses
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Course Statistics -->
    <div class="row mt-5">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Course Statistics</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-3">
                            <div class="h4 text-primary"><?php echo count($courses); ?></div>
                            <small class="text-muted">Available Courses</small>
                        </div>
                        <div class="col-md-3">
                            <div class="h4 text-success">
                                <?php echo count(array_filter($courses, function($c) { return $c['my_enrollment_status'] === 'enrolled'; })); ?>
                            </div>
                            <small class="text-muted">My Enrollments</small>
                        </div>
                        <div class="col-md-3">
                            <div class="h4 text-info">
                                <?php echo count(array_unique(array_column($courses, 'department'))); ?>
                            </div>
                            <small class="text-muted">Departments</small>
                        </div>
                        <div class="col-md-3">
                            <div class="h4 text-warning">
                                <?php echo count(array_filter($courses, function($c) { return $c['current_enrollments'] >= $c['max_students']; })); ?>
                            </div>
                            <small class="text-muted">Full Courses</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Course Details Modal -->
<div class="modal fade" id="courseDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Course Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="courseDetailsContent">
                <!-- Course details will be loaded here -->
            </div>
        </div>
    </div>
</div>

<script>
function viewCourseDetails(courseId) {
    // In a real implementation, you would fetch course details via AJAX
    // For now, we'll show a simple message
    document.getElementById('courseDetailsContent').innerHTML = `
        <div class="text-center py-4">
            <i class="fas fa-info-circle fa-2x text-info mb-3"></i>
            <h6>Course Details</h6>
            <p class="text-muted">Detailed course information would be displayed here.</p>
            <p class="text-muted">This feature can be enhanced to show:</p>
            <ul class="text-start text-muted">
                <li>Complete course description</li>
                <li>Prerequisites and requirements</li>
                <li>Instructor information</li>
                <li>Schedule and meeting times</li>
                <li>Syllabus and materials</li>
            </ul>
        </div>
    `;
    
    const modal = new bootstrap.Modal(document.getElementById('courseDetailsModal'));
    modal.show();
}

function enrollInCourse(courseId) {
    if (confirm('Are you sure you want to enroll in this course?')) {
        const csrfToken = '<?php echo generate_csrf_token(); ?>';
        
        // Show loading state
        const enrollBtn = document.querySelector(`button[onclick="enrollInCourse(${courseId})"]`);
        const originalText = enrollBtn.innerHTML;
        enrollBtn.disabled = true;
        enrollBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Enrolling...';
        
        // Send enrollment request
        fetch('<?php echo BASE_URL; ?>api/course-enrollment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `action=enroll&course_id=${courseId}&csrf_token=${csrfToken}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Show success message
                Swal.fire({
                    title: 'Success!',
                    text: data.message,
                    icon: 'success',
                    confirmButtonText: 'OK'
                }).then(() => {
                    // Reload page to update enrollment status
                    window.location.reload();
                });
            } else {
                // Show error message
                Swal.fire({
                    title: 'Error!',
                    text: data.message,
                    icon: 'error',
                    confirmButtonText: 'OK'
                });
                
                // Restore button state
                enrollBtn.disabled = false;
                enrollBtn.innerHTML = originalText;
            }
        })
        .catch(error => {
            console.error('Enrollment error:', error);
            Swal.fire({
                title: 'Error!',
                text: 'An error occurred while enrolling. Please try again.',
                icon: 'error',
                confirmButtonText: 'OK'
            });
            
            // Restore button state
            enrollBtn.disabled = false;
            enrollBtn.innerHTML = originalText;
        });
    }
}

function unenrollFromCourse(courseId) {
    Swal.fire({
        title: 'Are you sure?',
        text: 'You will be unenrolled from this course. This action may not be reversible.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, unenroll me!'
    }).then((result) => {
        if (result.isConfirmed) {
            const csrfToken = '<?php echo generate_csrf_token(); ?>';
            
            // Send unenrollment request
            fetch('<?php echo BASE_URL; ?>api/course-enrollment.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=unenroll&course_id=${courseId}&csrf_token=${csrfToken}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Success!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonText: 'OK'
                    }).then(() => {
                        window.location.reload();
                    });
                } else {
                    Swal.fire({
                        title: 'Error!',
                        text: data.message,
                        icon: 'error',
                        confirmButtonText: 'OK'
                    });
                }
            })
            .catch(error => {
                console.error('Unenrollment error:', error);
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while unenrolling. Please try again.',
                    icon: 'error',
                    confirmButtonText: 'OK'
                });
            });
        }
    });
}
</script>

<?php include '../includes/footer.php'; ?>