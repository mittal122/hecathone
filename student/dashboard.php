<?php
require_once '../config/config.php';
require_login();

$page_title = 'Dashboard';

// Handle theme toggle
if ($_POST['action'] ?? '' === 'toggle_theme') {
    $new_theme = $_SESSION['theme'] === 'dark' ? 'light' : 'dark';
    $_SESSION['theme'] = $new_theme;
    
    $stmt = $pdo->prepare("UPDATE users SET theme_preference = ? WHERE id = ?");
    $stmt->execute([$new_theme, $_SESSION['user_id']]);
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'theme' => $new_theme]);
    exit;
}

// Get student profile information
$stmt = $pdo->prepare("SELECT u.*, sp.* FROM users u 
                      JOIN student_profiles sp ON u.id = sp.user_id 
                      WHERE u.id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

if (!$student) {
    // Create basic profile if doesn't exist
    $stmt = $pdo->prepare("INSERT INTO student_profiles (user_id, student_id, first_name, last_name) 
                          VALUES (?, ?, 'Student', 'User')");
    $student_id = 'STU' . str_pad($_SESSION['user_id'], 6, '0', STR_PAD_LEFT);
    $stmt->execute([$_SESSION['user_id'], $student_id]);
    
    // Reload student data
    $stmt = $pdo->prepare("SELECT u.*, sp.* FROM users u 
                          JOIN student_profiles sp ON u.id = sp.user_id 
                          WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
}

// Get recent activities for the student
try {
    $stmt = $pdo->prepare("SELECT action, details, created_at FROM activity_logs 
                          WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
    $stmt->execute([$_SESSION['user_id']]);
    $activities = $stmt->fetchAll();
} catch (Exception $e) {
    $activities = [];
}

include '../includes/header.php';
?>

<div class="container-fluid px-4">
    <!-- Welcome Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h4 class="mb-1">Welcome back, <?php echo htmlspecialchars($student['first_name'] ?? 'Student'); ?>!</h4>
                            <p class="text-muted mb-0">
                                <?php echo htmlspecialchars($student['course'] ?: 'Course not specified'); ?> • 
                                ID: <?php echo htmlspecialchars($student['student_id'] ?? 'N/A'); ?>
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <?php if ($student['profile_picture'] ?? null): ?>
                                <img src="<?php echo BASE_URL . $student['profile_picture']; ?>" 
                                     alt="Profile" class="rounded-circle" style="width: 60px; height: 60px; object-fit: cover;">
                            <?php else: ?>
                                <div class="bg-primary rounded-circle d-inline-flex align-items-center justify-content-center" 
                                     style="width: 60px; height: 60px;">
                                    <i class="fas fa-user text-white"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Stats -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="text-primary mb-2">
                        <i class="fas fa-graduation-cap fa-2x"></i>
                    </div>
                    <h5 class="fw-bold text-dark"><?php echo $student['gpa'] ? number_format($student['gpa'], 1) : 'N/A'; ?></h5>
                    <p class="text-muted mb-0">Current GPA</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="text-success mb-2">
                        <i class="fas fa-calendar-alt fa-2x"></i>
                    </div>
                    <h5 class="fw-bold text-dark">Year <?php echo $student['year_of_study'] ?? 'N/A'; ?></h5>
                    <p class="text-muted mb-0">Academic Year</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="text-info mb-2">
                        <i class="fas fa-building fa-2x"></i>
                    </div>
                    <h6 class="fw-bold text-dark"><?php echo htmlspecialchars($student['department'] ?: 'Not set'); ?></h6>
                    <p class="text-muted mb-0">Department</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="row g-4">
        <!-- Quick Actions and Recent Activity -->
        <div class="col-lg-8">
            <!-- Quick Actions -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <h5 class="card-title mb-3">Quick Actions</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <a href="profile.php" class="btn btn-outline-primary w-100 py-3">
                                <i class="fas fa-user me-2"></i>Update Profile
                            </a>
                        </div>
                        <div class="col-md-6">
                            <a href="#" class="btn btn-outline-info w-100 py-3">
                                <i class="fas fa-download me-2"></i>Download Records
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Recent Activity -->
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="card-title mb-3">
                        <i class="fas fa-history me-2"></i>Recent Activity
                    </h6>
                    <?php if (!empty($activities)): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($activities as $activity): ?>
                                <div class="list-group-item border-0 px-0 py-2">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <span class="fw-medium"><?php echo htmlspecialchars($activity['action']); ?></span>
                                            <?php if (!empty($activity['details'])): ?>
                                                <small class="text-muted d-block"><?php echo htmlspecialchars($activity['details']); ?></small>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted"><?php echo date('M j, g:i A', strtotime($activity['created_at'])); ?></small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center text-muted py-4">
                            <i class="fas fa-clock fa-2x mb-2 opacity-50"></i>
                            <p class="mb-0">No recent activity</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Profile Status -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <h6 class="card-title mb-3">
                        <i class="fas fa-user-check me-2"></i>Profile Status
                    </h6>
                    <?php
                    $required_fields = ['first_name', 'last_name', 'phone', 'course'];
                    $completed = 0;
                    foreach ($required_fields as $field) {
                        if (!empty($student[$field])) $completed++;
                    }
                    $percentage = ($completed / count($required_fields)) * 100;
                    ?>
                    <div class="text-center mb-3">
                        <h4 class="text-primary mb-1"><?php echo round($percentage); ?>%</h4>
                        <small class="text-muted">Complete</small>
                        <div class="progress mt-2" style="height: 8px;">
                            <div class="progress-bar bg-primary" style="width: <?php echo $percentage; ?>%"></div>
                        </div>
                    </div>
                    
                    <div class="row text-center g-2 mb-3">
                        <div class="col-6">
                            <div class="p-2 bg-light rounded">
                                <small class="text-muted d-block">Fields</small>
                                <strong><?php echo $completed; ?>/<?php echo count($required_fields); ?></strong>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 bg-light rounded">
                                <small class="text-muted d-block">Status</small>
                                <strong class="<?php echo $percentage == 100 ? 'text-success' : 'text-warning'; ?>">
                                    <?php echo $percentage == 100 ? 'Complete' : 'Pending'; ?>
                                </strong>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($percentage < 100): ?>
                        <a href="profile.php" class="btn btn-primary btn-sm w-100">
                            <i class="fas fa-edit me-1"></i>Complete Profile
                        </a>
                    <?php else: ?>
                        <div class="text-center text-success">
                            <i class="fas fa-check-circle me-1"></i>Profile Complete
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Settings Quick Access -->
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="card-title mb-3">
                        <i class="fas fa-cog me-2"></i>Settings
                    </h6>
                    <p class="text-muted small mb-3">Account preferences</p>
                    
                    <div class="d-grid gap-2">
                        <a href="profile.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-user me-1"></i>Edit Profile
                        </a>
                        <button class="btn btn-outline-secondary btn-sm" onclick="toggleTheme()">
                            <i class="fas fa-palette me-1"></i>Change Theme
                        </button>
                    </div>
                    
                    <hr class="my-3">
                    
                    <div class="text-center">
                        <small class="text-muted">
                            Last login:<br>
                            <strong><?php echo isset($_SESSION['last_login']) ? date('M j, Y g:i A', strtotime($_SESSION['last_login'])) : date('M j, Y g:i A'); ?></strong>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>