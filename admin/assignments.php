<?php
require_once '../config/config.php';
require_admin();

$page_title = 'Assignment Management';
$errors = [];
$success = '';

// Handle assignment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'add_assignment') {
            $course_id = (int)$_POST['course_id'];
            $title = sanitize_input($_POST['title']);
            $description = sanitize_input($_POST['description']);
            $assignment_type = sanitize_input($_POST['assignment_type']);
            $due_date = $_POST['due_date'];
            $max_points = (float)$_POST['max_points'];
            $instructions = sanitize_input($_POST['instructions']);
            
            // Validation
            if (empty($title) || empty($course_id) || empty($due_date)) {
                $errors[] = 'Title, course, and due date are required.';
            }
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO assignments (course_id, title, description, assignment_type, due_date, max_points, instructions, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$course_id, $title, $description, $assignment_type, $due_date, $max_points, $instructions, $_SESSION['user_id']]);
                    
                    log_activity($_SESSION['user_id'], 'Assignment Created', 'Created assignment: ' . $title);
                    $success = 'Assignment created successfully!';
                } catch (Exception $e) {
                    $errors[] = 'Failed to create assignment. Please try again.';
                }
            }
        }
        
        if ($action === 'grade_submission') {
            $submission_id = (int)$_POST['submission_id'];
            $points_awarded = (float)$_POST['points_awarded'];
            $feedback = sanitize_input($_POST['feedback']);
            $status = 'graded';
            
            try {
                $stmt = $pdo->prepare("UPDATE assignment_submissions SET points_awarded = ?, feedback = ?, status = ?, graded_at = NOW(), graded_by = ? WHERE id = ?");
                $stmt->execute([$points_awarded, $feedback, $status, $_SESSION['user_id'], $submission_id]);
                
                log_activity($_SESSION['user_id'], 'Assignment Graded', 'Graded submission ID: ' . $submission_id);
                echo json_encode(['success' => true]);
                exit;
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to grade submission']);
                exit;
            }
        }
    }
}

// Get assignments with submission stats
$search = $_GET['search'] ?? '';
$course_filter = $_GET['course'] ?? '';
$type_filter = $_GET['type'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$per_page = 10;
$offset = ($page - 1) * $per_page;

$where_conditions = ['1=1'];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "a.title LIKE ?";
    $params[] = "%$search%";
}

if (!empty($course_filter)) {
    $where_conditions[] = "a.course_id = ?";
    $params[] = $course_filter;
}

if (!empty($type_filter)) {
    $where_conditions[] = "a.assignment_type = ?";
    $params[] = $type_filter;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get assignments with submission stats
$sql = "SELECT a.*, c.course_code, c.course_name,
               COUNT(DISTINCT asub.id) as total_submissions,
               COUNT(CASE WHEN asub.status = 'graded' THEN 1 END) as graded_submissions,
               COUNT(CASE WHEN asub.status = 'submitted' THEN 1 END) as pending_submissions,
               AVG(CASE WHEN asub.status = 'graded' THEN asub.points_awarded END) as avg_grade
        FROM assignments a 
        LEFT JOIN courses c ON a.course_id = c.id
        LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id
        $where_clause 
        GROUP BY a.id 
        ORDER BY a.created_at DESC 
        LIMIT $per_page OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$assignments = $stmt->fetchAll();

// Get total count for pagination
$count_sql = "SELECT COUNT(DISTINCT a.id) as total FROM assignments a LEFT JOIN courses c ON a.course_id = c.id $where_clause";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_assignments = $count_stmt->fetch()['total'];
$total_pages = ceil($total_assignments / $per_page);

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
            <h4 class="mb-1">Assignment Management</h4>
            <p class="text-muted mb-0">Create and manage course assignments and track submissions</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addAssignmentModal">
            <i class="fas fa-plus me-2"></i>Create Assignment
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
                    <label class="form-label">Type</label>
                    <select class="form-control" name="type">
                        <option value="">All Types</option>
                        <option value="homework" <?php echo $type_filter === 'homework' ? 'selected' : ''; ?>>Homework</option>
                        <option value="quiz" <?php echo $type_filter === 'quiz' ? 'selected' : ''; ?>>Quiz</option>
                        <option value="exam" <?php echo $type_filter === 'exam' ? 'selected' : ''; ?>>Exam</option>
                        <option value="project" <?php echo $type_filter === 'project' ? 'selected' : ''; ?>>Project</option>
                        <option value="lab" <?php echo $type_filter === 'lab' ? 'selected' : ''; ?>>Lab</option>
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

    <!-- Assignments Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Assignment</th>
                            <th>Course</th>
                            <th>Type</th>
                            <th>Due Date</th>
                            <th>Points</th>
                            <th>Submissions</th>
                            <th>Avg Grade</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($assignments)): ?>
                            <?php foreach ($assignments as $assignment): ?>
                                <?php
                                $is_overdue = strtotime($assignment['due_date']) < time();
                                $due_date = new DateTime($assignment['due_date']);
                                ?>
                                <tr>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($assignment['title']); ?></strong>
                                            <?php if ($assignment['description']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars(substr($assignment['description'], 0, 50)); ?>...</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-info">
                                            <?php echo htmlspecialchars($assignment['course_code']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?php echo ucfirst($assignment['assignment_type']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="<?php echo $is_overdue ? 'text-danger' : ''; ?>">
                                            <?php echo $due_date->format('M j, Y'); ?>
                                            <br><small><?php echo $due_date->format('g:i A'); ?></small>
                                            <?php if ($is_overdue): ?>
                                                <br><small class="text-danger"><i class="fas fa-exclamation-triangle"></i> Overdue</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?php echo $assignment['max_points']; ?></strong> pts
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column">
                                            <span class="badge bg-success mb-1">
                                                <?php echo $assignment['graded_submissions']; ?> Graded
                                            </span>
                                            <span class="badge bg-warning">
                                                <?php echo $assignment['pending_submissions']; ?> Pending
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($assignment['avg_grade'] !== null): ?>
                                            <span class="badge bg-primary">
                                                <?php echo number_format($assignment['avg_grade'], 1); ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="assignment-submissions.php?id=<?php echo $assignment['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary" title="View Submissions">
                                                <i class="fas fa-list"></i>
                                            </a>
                                            <a href="assignment-edit.php?id=<?php echo $assignment['id']; ?>" 
                                               class="btn btn-sm btn-outline-warning" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <button class="btn btn-sm btn-outline-danger" 
                                                    onclick="deleteAssignment(<?php echo $assignment['id']; ?>)" title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <i class="fas fa-clipboard-list fa-2x text-muted mb-2"></i>
                                    <p class="text-muted">No assignments found</p>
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
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&course=<?php echo urlencode($course_filter); ?>&type=<?php echo urlencode($type_filter); ?>">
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

<!-- Add Assignment Modal -->
<div class="modal fade" id="addAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create New Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="action" value="add_assignment">
                    
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Assignment Title *</label>
                            <input type="text" class="form-control" name="title" required>
                        </div>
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
                            <label class="form-label">Assignment Type</label>
                            <select class="form-control" name="assignment_type">
                                <option value="homework">Homework</option>
                                <option value="quiz">Quiz</option>
                                <option value="exam">Exam</option>
                                <option value="project">Project</option>
                                <option value="lab">Lab</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Due Date *</label>
                            <input type="datetime-local" class="form-control" name="due_date" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Max Points</label>
                            <input type="number" class="form-control" name="max_points" value="100" min="1" step="0.1">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Instructions</label>
                            <textarea class="form-control" name="instructions" rows="4" 
                                     placeholder="Detailed instructions for students..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Assignment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteAssignment(assignmentId) {
    if (confirm('Are you sure you want to delete this assignment? This action cannot be undone.')) {
        // Add delete functionality here
        alert('Delete functionality will be implemented');
    }
}

// Set minimum date to current date/time
document.addEventListener('DOMContentLoaded', function() {
    const dueDateInput = document.querySelector('input[name="due_date"]');
    if (dueDateInput) {
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        dueDateInput.min = now.toISOString().slice(0, 16);
    }
});
</script>

<?php include '../includes/footer.php'; ?>