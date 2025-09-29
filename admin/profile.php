<?php
require_once '../config/config.php';
require_admin();

$page_title = 'Admin Profile';
$errors = [];
$success = '';

// Get current admin data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch();

if (!$admin) {
    $_SESSION['flash_message'] = 'Admin profile not found.';
    $_SESSION['flash_type'] = 'danger';
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'])) {
        $errors[] = 'Invalid security token.';
    } else {
        // Handle profile picture upload
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = '../assets/uploads/profiles/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_info = pathinfo($_FILES['profile_picture']['name']);
            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
            
            if (in_array(strtolower($file_info['extension']), $allowed_types)) {
                if ($_FILES['profile_picture']['size'] <= MAX_FILE_SIZE) {
                    $filename = 'admin_' . $_SESSION['user_id'] . '_' . time() . '.' . $file_info['extension'];
                    $upload_path = $upload_dir . $filename;
                    
                    if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                        // Delete old profile picture
                        if ($admin['profile_picture'] && file_exists('../' . $admin['profile_picture'])) {
                            unlink('../' . $admin['profile_picture']);
                        }
                        
                        $profile_picture = 'assets/uploads/profiles/' . $filename;
                        
                        // Update profile picture in database
                        $stmt = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                        $stmt->execute([$profile_picture, $_SESSION['user_id']]);
                        
                        $_SESSION['profile_picture'] = $profile_picture;
                    } else {
                        $errors[] = 'Failed to upload profile picture.';
                    }
                } else {
                    $errors[] = 'Profile picture size must be less than ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB.';
                }
            } else {
                $errors[] = 'Invalid file type. Please upload JPG, JPEG, PNG, or GIF files only.';
            }
        }
        
        // Validate and sanitize input
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Validation
        if (empty($full_name)) {
            $errors[] = 'Full name is required.';
        }
        
        if (empty($email)) {
            $errors[] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            // Check if email is already taken by another user
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $_SESSION['user_id']]);
            if ($stmt->fetch()) {
                $errors[] = 'Email address is already taken.';
            }
        }
        
        if (!empty($phone) && !preg_match('/^[\+]?[0-9\s\-\(\)]{10,15}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        
        // Password change validation
        if (!empty($new_password)) {
            if (empty($current_password)) {
                $errors[] = 'Current password is required to change password.';
            } elseif (!password_verify($current_password, $admin['password'])) {
                $errors[] = 'Current password is incorrect.';
            } elseif (strlen($new_password) < 6) {
                $errors[] = 'New password must be at least 6 characters long.';
            } elseif ($new_password !== $confirm_password) {
                $errors[] = 'New passwords do not match.';
            }
        }
        
        if (empty($errors)) {
            try {
                // Update user information
                if (!empty($new_password)) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, password = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$full_name, $email, $phone, $hashed_password, $_SESSION['user_id']]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$full_name, $email, $phone, $_SESSION['user_id']]);
                }
                
                // Update session data
                $_SESSION['user_name'] = $full_name;
                $_SESSION['user_email'] = $email;
                
                // Log activity
                log_activity($_SESSION['user_id'], 'profile_updated', 'Admin profile updated');
                
                $success = 'Profile updated successfully!';
                
                // Refresh admin data
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $admin = $stmt->fetch();
                
            } catch (PDOException $e) {
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Get admin statistics for dashboard
$admin_stats = [];
try {
    // Total students managed
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
    $stmt->execute();
    $admin_stats['total_students'] = $stmt->fetch()['total'] ?? 0;
    
    // Total courses
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM courses");
    $stmt->execute();
    $admin_stats['total_courses'] = $stmt->fetch()['total'] ?? 0;
    
    // Total assignments
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM assignments");
    $stmt->execute();
    $admin_stats['total_assignments'] = $stmt->fetch()['total'] ?? 0;
    
    // Recent activities by admin
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM activity_logs WHERE user_id = ? AND DATE(created_at) = CURDATE()");
    $stmt->execute([$_SESSION['user_id']]);
    $admin_stats['today_activities'] = $stmt->fetch()['total'] ?? 0;
    
} catch (PDOException $e) {
    // Silently handle errors for stats
}

include '../includes/header.php';
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-lg-4">
            <!-- Profile Card -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body text-center">
                    <div class="position-relative d-inline-block mb-3">
                        <?php if ($admin['profile_picture']): ?>
                            <img src="<?php echo BASE_URL . $admin['profile_picture']; ?>" 
                                 alt="Profile Picture" 
                                 class="rounded-circle border" 
                                 style="width: 120px; height: 120px; object-fit: cover;">
                        <?php else: ?>
                            <div class="bg-primary rounded-circle d-flex align-items-center justify-content-center border"
                                 style="width: 120px; height: 120px;">
                                <i class="fas fa-user-shield text-white" style="font-size: 3rem;"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <h4 class="mb-1"><?php echo htmlspecialchars($admin['full_name']); ?></h4>
                    <p class="text-muted mb-3">
                        <i class="fas fa-crown me-1"></i>Administrator
                    </p>
                    <p class="text-muted mb-3">
                        <i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($admin['email']); ?>
                    </p>
                    
                    <div class="row text-center mt-4">
                        <div class="col-6">
                            <div class="border-end">
                                <h5 class="mb-0 text-primary"><?php echo $admin_stats['total_students']; ?></h5>
                                <small class="text-muted">Students</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <h5 class="mb-0 text-success"><?php echo $admin_stats['today_activities']; ?></h5>
                            <small class="text-muted">Today's Actions</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Quick Stats -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-bar me-2"></i>Quick Stats
                    </h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span><i class="fas fa-book text-primary me-2"></i>Total Courses</span>
                        <span class="badge bg-primary"><?php echo $admin_stats['total_courses']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span><i class="fas fa-clipboard-list text-warning me-2"></i>Assignments</span>
                        <span class="badge bg-warning"><?php echo $admin_stats['total_assignments']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span><i class="fas fa-users text-success me-2"></i>Students</span>
                        <span class="badge bg-success"><?php echo $admin_stats['total_students']; ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-calendar text-info me-2"></i>Member Since</span>
                        <span class="text-muted"><?php echo date('M Y', strtotime($admin['created_at'])); ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-8">
            <!-- Profile Form -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0">
                        <i class="fas fa-user-edit me-2"></i>Edit Profile
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo htmlspecialchars($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <!-- Profile Picture Upload -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <label for="profile_picture" class="form-label">Profile Picture</label>
                                <input type="file" class="form-control" id="profile_picture" name="profile_picture" accept="image/*">
                                <div class="form-text">Max size: <?php echo MAX_FILE_SIZE / 1024 / 1024; ?>MB. Supported: JPG, PNG, GIF</div>
                            </div>
                        </div>
                        
                        <!-- Basic Information -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="full_name" class="form-label">Full Name *</label>
                                <input type="text" class="form-control" id="full_name" name="full_name" 
                                       value="<?php echo htmlspecialchars($admin['full_name']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label">Email Address *</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                            </div>
                        </div>
                        
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Account Status</label>
                                <div class="form-control-plaintext">
                                    <span class="badge bg-success">
                                        <i class="fas fa-check-circle me-1"></i>Active Administrator
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Password Change Section -->
                        <hr class="my-4">
                        <h6 class="mb-3">
                            <i class="fas fa-lock me-2"></i>Change Password
                        </h6>
                        
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label for="current_password" class="form-label">Current Password</label>
                                <input type="password" class="form-control" id="current_password" name="current_password">
                                <div class="form-text">Required only if changing password</div>
                            </div>
                            <div class="col-md-4">
                                <label for="new_password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="new_password" name="new_password">
                                <div class="form-text">Min 6 characters</div>
                            </div>
                            <div class="col-md-4">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password">
                            </div>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="d-flex justify-content-between">
                            <a href="dashboard.php" class="btn btn-outline-secondary">
                                <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Update Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Form validation
document.getElementById('new_password').addEventListener('input', function() {
    const newPassword = this.value;
    const confirmPassword = document.getElementById('confirm_password');
    const currentPassword = document.getElementById('current_password');
    
    if (newPassword.length > 0) {
        currentPassword.required = true;
        confirmPassword.required = true;
    } else {
        currentPassword.required = false;
        confirmPassword.required = false;
    }
});

document.getElementById('confirm_password').addEventListener('input', function() {
    const newPassword = document.getElementById('new_password').value;
    const confirmPassword = this.value;
    
    if (newPassword !== confirmPassword) {
        this.setCustomValidity('Passwords do not match');
    } else {
        this.setCustomValidity('');
    }
});

// Profile picture preview
document.getElementById('profile_picture').addEventListener('change', function() {
    const file = this.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            // Create preview if needed
            console.log('Profile picture selected:', file.name);
        };
        reader.readAsDataURL(file);
    }
});
</script>

<?php include '../includes/footer.php'; ?>