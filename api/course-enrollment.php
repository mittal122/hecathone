<?php
require_once '../config/config.php';
require_student();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Verify CSRF token
if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

try {
    $course_id = (int) ($_POST['course_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    
    if (!$course_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid course ID']);
        exit;
    }
    
    // Get student profile
    $stmt = $pdo->prepare("SELECT * FROM student_profiles WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student_profile = $stmt->fetch();
    
    if (!$student_profile) {
        echo json_encode(['success' => false, 'message' => 'Student profile not found']);
        exit;
    }
    
    // Get course details
    $stmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND status = 'active'");
    $stmt->execute([$course_id]);
    $course = $stmt->fetch();
    
    if (!$course) {
        echo json_encode(['success' => false, 'message' => 'Course not found or inactive']);
        exit;
    }
    
    if ($action === 'enroll') {
        // Check if already enrolled
        $stmt = $pdo->prepare("SELECT * FROM course_enrollments WHERE course_id = ? AND student_id = ?");
        $stmt->execute([$course_id, $student_profile['id']]);
        $existing_enrollment = $stmt->fetch();
        
        if ($existing_enrollment) {
            if ($existing_enrollment['status'] === 'enrolled') {
                echo json_encode(['success' => false, 'message' => 'You are already enrolled in this course']);
                exit;
            } elseif ($existing_enrollment['status'] === 'pending') {
                echo json_encode(['success' => false, 'message' => 'Your enrollment is pending approval']);
                exit;
            }
        }
        
        // Check course capacity
        $stmt = $pdo->prepare("SELECT COUNT(*) as enrolled FROM course_enrollments WHERE course_id = ? AND status = 'enrolled'");
        $stmt->execute([$course_id]);
        $enrollment_count = $stmt->fetch()['enrolled'];
        
        if ($enrollment_count >= $course['max_students']) {
            echo json_encode(['success' => false, 'message' => 'Course is full. No more spots available.']);
            exit;
        }
        
        // Check prerequisites (if any)
        if (!empty($course['prerequisites'])) {
            $prerequisites = json_decode($course['prerequisites'], true) ?: [];
            foreach ($prerequisites as $prereq_id) {
                $stmt = $pdo->prepare("SELECT * FROM course_enrollments WHERE course_id = ? AND student_id = ? AND status = 'completed'");
                $stmt->execute([$prereq_id, $student_profile['id']]);
                if (!$stmt->fetch()) {
                    $stmt = $pdo->prepare("SELECT course_name FROM courses WHERE id = ?");
                    $stmt->execute([$prereq_id]);
                    $prereq_course = $stmt->fetch();
                    $prereq_name = $prereq_course ? $prereq_course['course_name'] : "Course ID $prereq_id";
                    echo json_encode(['success' => false, 'message' => "Prerequisite not met: $prereq_name"]);
                    exit;
                }
            }
        }
        
        // Enroll student (set to 'enrolled' for immediate enrollment, or 'pending' for approval workflow)
        $enrollment_status = 'enrolled'; // Can be changed to 'pending' if approval is required
        
        if ($existing_enrollment) {
            // Update existing enrollment
            $stmt = $pdo->prepare("UPDATE course_enrollments SET status = ?, enrollment_date = NOW() WHERE id = ?");
            $stmt->execute([$enrollment_status, $existing_enrollment['id']]);
        } else {
            // Create new enrollment
            $stmt = $pdo->prepare("INSERT INTO course_enrollments (course_id, student_id, status, enrollment_date) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$course_id, $student_profile['id'], $enrollment_status]);
        }
        
        // Log activity
        log_activity($_SESSION['user_id'], 'course_enrolled', "Enrolled in course: {$course['course_name']}");
        
        $message = $enrollment_status === 'enrolled' 
            ? 'Successfully enrolled in the course!' 
            : 'Enrollment request submitted. Awaiting approval.';
            
        echo json_encode([
            'success' => true, 
            'message' => $message,
            'status' => $enrollment_status
        ]);
        
    } elseif ($action === 'unenroll') {
        // Check if enrolled
        $stmt = $pdo->prepare("SELECT * FROM course_enrollments WHERE course_id = ? AND student_id = ? AND status IN ('enrolled', 'pending')");
        $stmt->execute([$course_id, $student_profile['id']]);
        $enrollment = $stmt->fetch();
        
        if (!$enrollment) {
            echo json_encode(['success' => false, 'message' => 'You are not enrolled in this course']);
            exit;
        }
        
        // Check if course has started (optional restriction)
        $course_start = strtotime($course['start_date']);
        $current_time = time();
        $grace_period = 7 * 24 * 60 * 60; // 7 days grace period
        
        if ($course_start && $current_time > ($course_start + $grace_period)) {
            echo json_encode(['success' => false, 'message' => 'Cannot unenroll after course grace period']);
            exit;
        }
        
        // Remove enrollment
        $stmt = $pdo->prepare("DELETE FROM course_enrollments WHERE id = ?");
        $stmt->execute([$enrollment['id']]);
        
        // Log activity
        log_activity($_SESSION['user_id'], 'course_unenrolled', "Unenrolled from course: {$course['course_name']}");
        
        echo json_encode([
            'success' => true, 
            'message' => 'Successfully unenrolled from the course'
        ]);
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
    
} catch (PDOException $e) {
    error_log("Course enrollment error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error occurred']);
} catch (Exception $e) {
    error_log("Course enrollment error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while processing your request']);
}
?>