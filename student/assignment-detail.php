<?php
require_once '../config/config.php';
require_student();

$assignment_id = (int)($_GET['id'] ?? 0);
if (!$assignment_id) {
    header('Location: assignments.php');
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

// Get assignment details with course info and submission status
$sql = "SELECT a.*, c.course_code, c.course_name,
               asub.id as submission_id, asub.status as submission_status, 
               asub.submitted_at, asub.grade, asub.feedback, 
               asub.graded_at, asub.graded_by, asub.submission_text,
               CASE WHEN a.due_date < NOW() THEN 1 ELSE 0 END as is_overdue,
               TIMESTAMPDIFF(HOUR, NOW(), a.due_date) as hours_until_due
        FROM assignments a
        JOIN courses c ON a.course_id = c.id
        JOIN course_enrollments ce ON c.id = ce.course_id
        LEFT JOIN assignment_submissions asub ON a.id = asub.assignment_id AND asub.student_id = ?
        WHERE a.id = ? AND ce.student_id = ? AND ce.status = 'enrolled'";

$stmt = $pdo->prepare($sql);
$stmt->execute([$_SESSION['user_id'], $assignment_id, $student_profile['id']]);
$assignment = $stmt->fetch();

if (!$assignment) {
    header('Location: assignments.php');
    exit;
}

$page_title = $assignment['title'];

// Handle assignment submission
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'submit_assignment') {
            $submission_text = sanitize_input($_POST['submission_text']);
            
            if (empty($submission_text)) {
                $errors[] = 'Submission text is required.';
            }
            
            if ($assignment['is_overdue']) {
                $errors[] = 'This assignment is overdue and cannot be submitted.';
            }
            
            if (empty($errors)) {
                try {
                    if ($assignment['submission_id']) {
                        // Update existing submission
                        $stmt = $pdo->prepare("UPDATE assignment_submissions SET submission_text = ?, status = 'submitted', submitted_at = NOW() WHERE id = ?");
                        $stmt->execute([$submission_text, $assignment['submission_id']]);
                    } else {
                        // Create new submission
                        $stmt = $pdo->prepare("INSERT INTO assignment_submissions (assignment_id, student_id, submission_text, status, submitted_at) VALUES (?, ?, ?, 'submitted', NOW())");
                        $stmt->execute([$assignment_id, $_SESSION['user_id'], $submission_text]);
                    }
                    
                    log_activity($_SESSION['user_id'], 'Assignment Submitted', 'Submitted assignment: ' . $assignment['title']);
                    $success = 'Assignment submitted successfully!';
                    
                    // Refresh assignment data
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$_SESSION['user_id'], $assignment_id, $student_profile['id']]);
                    $assignment = $stmt->fetch();
                } catch (Exception $e) {
                    $errors[] = 'Failed to submit assignment. Please try again.';
                }
            }
        }
    }
}

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1"><?php echo htmlspecialchars($assignment['title']); ?></h4>
            <p class="text-muted mb-0">
                <span class="badge bg-info"><?php echo htmlspecialchars($assignment['course_code']); ?></span>
                <span class="badge bg-secondary ms-2"><?php echo ucfirst($assignment['type']); ?></span>
            </p>
        </div>
        <a href="assignments.php" class="btn btn-outline-primary">
            <i class="fas fa-arrow-left me-2"></i>Back to Assignments
        </a>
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

    <div class="row">
        <!-- Assignment Details -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Assignment Details</h6>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong>Course:</strong>
                            <p class="mb-0"><?php echo htmlspecialchars($assignment['course_name']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <strong>Type:</strong>
                            <p class="mb-0"><?php echo ucfirst($assignment['type']); ?></p>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong>Due Date:</strong>
                            <p class="mb-0 <?php echo $assignment['is_overdue'] ? 'text-danger' : ''; ?>">
                                <?php 
                                $due_date = new DateTime($assignment['due_date']);
                                echo $due_date->format('M j, Y g:i A'); 
                                ?>
                                <?php if ($assignment['is_overdue']): ?>
                                    <span class="badge bg-danger ms-2">OVERDUE</span>
                                <?php elseif ($assignment['hours_until_due'] <= 24 && $assignment['hours_until_due'] > 0): ?>
                                    <span class="badge bg-warning ms-2">DUE SOON</span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <strong>Points:</strong>
                            <p class="mb-0"><?php echo $assignment['total_points']; ?> points</p>
                        </div>
                    </div>

                    <?php if ($assignment['description']): ?>
                        <div class="mb-3">
                            <strong>Description:</strong>
                            <p class="mt-2"><?php echo nl2br(htmlspecialchars($assignment['description'])); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php if ($assignment['instructions']): ?>
                        <div class="mb-3">
                            <strong>Instructions:</strong>
                            <div class="mt-2 p-3 bg-light rounded">
                                <?php echo nl2br(htmlspecialchars($assignment['instructions'])); ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Submission Section -->
            <?php if ($assignment['submission_status'] === 'graded'): ?>
                <!-- Graded Submission View -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-success text-white">
                        <h6 class="mb-0"><i class="fas fa-check-circle me-2"></i>Graded Submission</h6>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <strong>Points Earned:</strong>
                                <h5 class="text-success"><?php echo $assignment['grade']; ?> / <?php echo $assignment['total_points']; ?></h5>
                                <small class="text-muted">
                                    <?php echo number_format(($assignment['grade'] / $assignment['total_points']) * 100, 1); ?>%
                                </small>
                            </div>
                            <div class="col-md-6">
                                <strong>Graded On:</strong>
                                <p class="mb-0"><?php echo date('M j, Y g:i A', strtotime($assignment['graded_at'])); ?></p>
                            </div>
                        </div>

                        <div class="mb-3">
                            <strong>Your Submission:</strong>
                            <div class="mt-2 p-3 bg-light rounded">
                                <?php echo nl2br(htmlspecialchars($assignment['submission_text'])); ?>
                            </div>
                        </div>

                        <?php if ($assignment['feedback']): ?>
                            <div class="mb-3">
                                <strong>Instructor Feedback:</strong>
                                <div class="mt-2 p-3 bg-warning bg-opacity-10 border border-warning rounded">
                                    <?php echo nl2br(htmlspecialchars($assignment['feedback'])); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($assignment['submission_status'] === 'submitted'): ?>
                <!-- Submitted but not graded -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-info text-white">
                        <h6 class="mb-0"><i class="fas fa-clock me-2"></i>Submitted - Awaiting Grade</h6>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <strong>Submitted On:</strong>
                            <p class="mb-0"><?php echo date('M j, Y g:i A', strtotime($assignment['submitted_at'])); ?></p>
                        </div>

                        <div class="mb-3">
                            <strong>Your Submission:</strong>
                            <div class="mt-2 p-3 bg-light rounded">
                                <?php echo nl2br(htmlspecialchars($assignment['submission_text'])); ?>
                            </div>
                        </div>

                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Your assignment has been submitted and is awaiting grading by your instructor.
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <!-- Submission Form -->
                <div class="card border-0 shadow-sm">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-upload me-2"></i>Submit Assignment</h6>
                    </div>
                    <div class="card-body">
                        <?php if ($assignment['is_overdue']): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                This assignment is overdue and cannot be submitted.
                            </div>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                <input type="hidden" name="action" value="submit_assignment">
                                
                                <div class="mb-3">
                                    <label class="form-label">Your Submission *</label>
                                    <textarea class="form-control" name="submission_text" rows="10" required 
                                             placeholder="Enter your assignment submission here..."><?php echo htmlspecialchars($assignment['submission_text'] ?? ''); ?></textarea>
                                    <div class="form-text">
                                        Please type or paste your assignment submission in the text area above.
                                    </div>
                                </div>

                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <?php if ($assignment['submission_text']): ?>
                                            <small class="text-muted">
                                                <i class="fas fa-save me-1"></i>Draft saved
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-paper-plane me-2"></i>Submit Assignment
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Assignment Status -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Status</h6>
                </div>
                <div class="card-body">
                    <?php
                    if ($assignment['submission_status'] === 'graded') {
                        $status_color = 'success';
                        $status_text = 'Graded';
                        $status_icon = 'fas fa-check-circle';
                    } elseif ($assignment['submission_status'] === 'submitted') {
                        $status_color = 'info';
                        $status_text = 'Submitted';
                        $status_icon = 'fas fa-clock';
                    } elseif ($assignment['is_overdue']) {
                        $status_color = 'danger';
                        $status_text = 'Overdue';
                        $status_icon = 'fas fa-exclamation-triangle';
                    } else {
                        $status_color = 'warning';
                        $status_text = 'Pending';
                        $status_icon = 'fas fa-hourglass-half';
                    }
                    ?>
                    <div class="text-center">
                        <i class="<?php echo $status_icon; ?> fa-3x text-<?php echo $status_color; ?> mb-3"></i>
                        <h5 class="text-<?php echo $status_color; ?>"><?php echo $status_text; ?></h5>
                        
                        <?php if (!$assignment['is_overdue'] && $assignment['submission_status'] !== 'submitted'): ?>
                            <p class="text-muted">
                                <?php
                                if ($assignment['hours_until_due'] > 24) {
                                    echo ceil($assignment['hours_until_due'] / 24) . ' days remaining';
                                } elseif ($assignment['hours_until_due'] > 0) {
                                    echo $assignment['hours_until_due'] . ' hours remaining';
                                } else {
                                    echo 'Due very soon!';
                                }
                                ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="course-detail.php?id=<?php echo $assignment['course_id']; ?>" 
                           class="btn btn-outline-info">
                            <i class="fas fa-book me-2"></i>View Course
                        </a>
                        <a href="assignments.php?course=<?php echo $assignment['course_id']; ?>" 
                           class="btn btn-outline-primary">
                            <i class="fas fa-list me-2"></i>Course Assignments
                        </a>
                        <?php if ($assignment['submission_status'] === 'graded'): ?>
                            <button class="btn btn-outline-success" onclick="window.print()">
                                <i class="fas fa-print me-2"></i>Print Grade
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>