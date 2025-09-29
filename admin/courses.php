<?php
require_once '../config/config.php';
require_admin();

$page_title = 'Course Management';
$errors = [];
$success = '';

// Handle course actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'add_course') {
            $course_code = sanitize_input($_POST['course_code']);
            $course_name = sanitize_input($_POST['course_name']);
            $description = sanitize_input($_POST['description']);
            $credits = (int)$_POST['credits'];
            $department = sanitize_input($_POST['department']);
            $semester = sanitize_input($_POST['semester']);
            $academic_year = sanitize_input($_POST['academic_year']);
            $max_students = (int)$_POST['max_students'];
            
            // Validation
            if (empty($course_code) || empty($course_name)) {
                $errors[] = 'Course code and name are required.';
            }
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO courses (course_code, course_name, description, credits, department, semester, academic_year, max_students) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$course_code, $course_name, $description, $credits, $department, $semester, $academic_year, $max_students]);
                    
                    log_activity($_SESSION['user_id'], 'Course Created', 'Created course: ' . $course_code . ' - ' . $course_name);
                    $success = 'Course created successfully!';
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        $errors[] = 'Course code already exists.';
                    } else {
                        $errors[] = 'Failed to create course. Please try again.';
                    }
                }
            }
        }
        
        if ($action === 'toggle_status') {
            $course_id = (int)$_POST['course_id'];
            $new_status = $_POST['status'] === 'active' ? 'inactive' : 'active';
            
            try {
                $stmt = $pdo->prepare("UPDATE courses SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $course_id]);
                
                log_activity($_SESSION['user_id'], 'Course Status Changed', 'Changed course status to: ' . $new_status);
                echo json_encode(['success' => true, 'status' => $new_status]);
                exit;
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to update status']);
                exit;
            }
        }
    }
}

// Get courses with enrollment counts
$search = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';
$status_filter = $_GET['status'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(c.course_code LIKE ? OR c.course_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($department_filter)) {
    $where_conditions[] = "c.department = ?";
    $params[] = $department_filter;
}

if (!empty($status_filter)) {
    $where_conditions[] = "c.status = ?";
    $params[] = $status_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get courses with enrollment count
$sql = "SELECT c.*, 
               COUNT(ce.id) as enrolled_students,
               (SELECT COUNT(*) FROM assignment_submissions asub 
                JOIN assignments a ON asub.assignment_id = a.id 
                WHERE a.course_id = c.id) as total_submissions
        FROM courses c 
        LEFT JOIN course_enrollments ce ON c.id = ce.course_id AND ce.status = 'enrolled'
        $where_clause 
        GROUP BY c.id 
        ORDER BY c.created_at DESC 
        LIMIT $per_page OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$courses = $stmt->fetchAll();

// Get total count for pagination
$count_sql = "SELECT COUNT(DISTINCT c.id) as total FROM courses c $where_clause";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_courses = $count_stmt->fetch()['total'];
$total_pages = ceil($total_courses / $per_page);

// Get departments for filter
$dept_stmt = $pdo->prepare("SELECT DISTINCT department FROM courses WHERE department IS NOT NULL ORDER BY department");
$dept_stmt->execute();
$departments = $dept_stmt->fetchAll();

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1">Course Management</h4>
            <p class="text-muted mb-0">Manage courses, enrollments, and academic programs</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourseModal">
            <i class="fas fa-plus me-2"></i>Add New Course
        </button>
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

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Search Courses</label>
                    <input type="text" class="form-control" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search by code or name...">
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
                    <label class="form-label">Status</label>
                    <select class="form-control" name="status">
                        <option value="">All Status</option>
                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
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

    <!-- Courses Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Course Code</th>
                            <th>Course Name</th>
                            <th>Department</th>
                            <th>Credits</th>
                            <th>Enrolled</th>
                            <th>Semester</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($courses)): ?>
                            <?php foreach ($courses as $course): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($course['course_code']); ?></strong>
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($course['course_name']); ?></strong>
                                            <?php if ($course['description']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars(substr($course['description'], 0, 60)); ?>...</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($course['department'] ?: 'N/A'); ?></td>
                                    <td><?php echo $course['credits']; ?></td>
                                    <td>
                                        <span class="badge bg-info">
                                            <?php echo $course['enrolled_students']; ?>/<?php echo $course['max_students']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($course['semester'] . ' ' . $course['academic_year']); ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $course['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($course['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button class="btn btn-sm btn-outline-primary" 
                                                    onclick="toggleCourseStatus(<?php echo $course['id']; ?>, '<?php echo $course['status']; ?>')">
                                                <i class="fas fa-toggle-<?php echo $course['status'] === 'active' ? 'on' : 'off'; ?>"></i>
                                            </button>
                                            <a href="course-details.php?id=<?php echo $course['id']; ?>" 
                                               class="btn btn-sm btn-outline-info">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="course-edit.php?id=<?php echo $course['id']; ?>" 
                                               class="btn btn-sm btn-outline-warning">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <i class="fas fa-book fa-2x text-muted mb-2"></i>
                                    <p class="text-muted">No courses found</p>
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
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($department_filter); ?>&status=<?php echo urlencode($status_filter); ?>">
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

<!-- Add Course Modal -->
<div class="modal fade" id="addCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="add_course">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Course Code *</label>
                            <input type="text" class="form-control" name="course_code" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Credits</label>
                            <input type="number" class="form-control" name="credits" value="3" min="1" max="6">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Course Name *</label>
                            <input type="text" class="form-control" name="course_name" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Department</label>
                            <input type="text" class="form-control" name="department">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Max Students</label>
                            <input type="number" class="form-control" name="max_students" value="50" min="1">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Semester</label>
                            <select class="form-control" name="semester">
                                <option value="Fall">Fall</option>
                                <option value="Spring">Spring</option>
                                <option value="Summer">Summer</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Academic Year</label>
                            <input type="text" class="form-control" name="academic_year" value="2024-25">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleCourseStatus(courseId, currentStatus) {
    if (confirm('Are you sure you want to change the course status?')) {
        fetch('', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `action=toggle_status&course_id=${courseId}&status=${currentStatus}&csrf_token=<?php echo generate_csrf_token(); ?>`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Failed to update status: ' + (data.message || 'Unknown error'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to update status');
        });
    }
}
</script>

<?php include '../includes/footer.php'; ?>