-- Academic Management System - Additional Tables
-- Add these tables to your existing database

-- Courses table
CREATE TABLE courses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    course_code VARCHAR(20) UNIQUE NOT NULL,
    course_name VARCHAR(255) NOT NULL,
    description TEXT,
    credits INT DEFAULT 3,
    department VARCHAR(100),
    prerequisites TEXT,
    semester VARCHAR(20),
    academic_year VARCHAR(10),
    instructor_id INT,
    max_students INT DEFAULT 50,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_course_code (course_code),
    INDEX idx_department (department),
    INDEX idx_semester (semester, academic_year)
);

-- Course enrollments
CREATE TABLE course_enrollments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    enrollment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('enrolled', 'dropped', 'completed') DEFAULT 'enrolled',
    final_grade CHAR(2),
    grade_points DECIMAL(3,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES student_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    UNIQUE KEY unique_enrollment (student_id, course_id),
    INDEX idx_student (student_id),
    INDEX idx_course (course_id),
    INDEX idx_status (status)
);

-- Assignments
CREATE TABLE assignments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    type ENUM('assignment', 'quiz', 'exam', 'project') DEFAULT 'assignment',
    total_points INT DEFAULT 100,
    due_date DATETIME,
    instructions TEXT,
    file_attachments JSON,
    created_by INT NOT NULL,
    status ENUM('draft', 'published', 'closed') DEFAULT 'draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_course (course_id),
    INDEX idx_due_date (due_date),
    INDEX idx_status (status)
);

-- Assignment submissions
CREATE TABLE assignment_submissions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    assignment_id INT NOT NULL,
    student_id INT NOT NULL,
    submission_text TEXT,
    file_attachments JSON,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    grade DECIMAL(5,2),
    max_grade DECIMAL(5,2),
    feedback TEXT,
    graded_by INT,
    graded_at TIMESTAMP NULL,
    status ENUM('submitted', 'graded', 'late', 'missing') DEFAULT 'submitted',
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES student_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (graded_by) REFERENCES users(id),
    UNIQUE KEY unique_submission (assignment_id, student_id),
    INDEX idx_assignment (assignment_id),
    INDEX idx_student (student_id),
    INDEX idx_status (status)
);

-- Attendance tracking
CREATE TABLE attendance_sessions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT NOT NULL,
    session_date DATE NOT NULL,
    session_time TIME,
    session_type ENUM('lecture', 'lab', 'tutorial', 'exam') DEFAULT 'lecture',
    topic VARCHAR(255),
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_course_date (course_id, session_date),
    INDEX idx_session_date (session_date)
);

-- Individual attendance records
CREATE TABLE attendance_records (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id INT NOT NULL,
    student_id INT NOT NULL,
    status ENUM('present', 'absent', 'late', 'excused') DEFAULT 'present',
    check_in_time TIMESTAMP NULL,
    notes TEXT,
    marked_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES student_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (marked_by) REFERENCES users(id),
    UNIQUE KEY unique_attendance (session_id, student_id),
    INDEX idx_session (session_id),
    INDEX idx_student (student_id),
    INDEX idx_status (status)
);

-- Grade categories (for different types of assessments)
CREATE TABLE grade_categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    weight DECIMAL(5,2) NOT NULL, -- percentage weight in final grade
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    INDEX idx_course (course_id)
);

-- Academic calendar events
CREATE TABLE academic_events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    event_type ENUM('exam', 'holiday', 'registration', 'deadline', 'meeting') DEFAULT 'exam',
    start_date DATE NOT NULL,
    end_date DATE,
    start_time TIME,
    end_time TIME,
    location VARCHAR(255),
    course_id INT NULL,
    created_by INT NOT NULL,
    status ENUM('scheduled', 'cancelled', 'completed') DEFAULT 'scheduled',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_course (course_id),
    INDEX idx_type (event_type)
);

-- Sample data for testing
INSERT INTO courses (course_code, course_name, description, credits, department, semester, academic_year) VALUES
('CS101', 'Introduction to Computer Science', 'Basic programming concepts and problem solving', 3, 'Computer Science', 'Fall', '2024-25'),
('MATH201', 'Calculus II', 'Advanced calculus including integration and series', 4, 'Mathematics', 'Fall', '2024-25'),
('ENG103', 'Technical Writing', 'Professional communication and documentation', 3, 'English', 'Fall', '2024-25'),
('PHY101', 'General Physics I', 'Mechanics, waves, and thermodynamics', 4, 'Physics', 'Fall', '2024-25'),
('CHEM101', 'General Chemistry', 'Atomic structure, bonding, and reactions', 3, 'Chemistry', 'Fall', '2024-25');

-- Sample grade categories
INSERT INTO grade_categories (course_id, name, weight, description) VALUES
(1, 'Assignments', 30.00, 'Regular homework and programming assignments'),
(1, 'Quizzes', 20.00, 'Weekly quizzes and small tests'),
(1, 'Midterm Exam', 20.00, 'Mid-semester examination'),
(1, 'Final Exam', 30.00, 'Comprehensive final examination');

-- Sample academic events
INSERT INTO academic_events (title, description, event_type, start_date, end_date, created_by) VALUES
('Fall Semester Registration', 'Course registration for Fall 2024', 'registration', '2024-08-15', '2024-08-30', 1),
('Midterm Exams Week', 'Mid-semester examinations', 'exam', '2024-10-15', '2024-10-19', 1),
('Thanksgiving Break', 'University holiday break', 'holiday', '2024-11-28', '2024-11-29', 1),
('Final Exams Week', 'End of semester examinations', 'exam', '2024-12-10', '2024-12-14', 1);