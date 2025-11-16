<?php
// teacher_activity.php
session_start();

// Database connection
$host = "sql210.infinityfree.com";
$user = "if0_40265243";
$pass = "rjL6bzbfrgcc";
$dbname = "if0_40265243_school_portal";
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Check if user is logged in and is a teacher
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'teacher') {
    header("Location: login.php");
    exit();
}

$teacher_id = $_SESSION['account_id'];
$teacher_name = $_SESSION['fullname'] ?? 'Teacher';
$message = '';
$error = '';

// Fetch assigned classes (subjects and sections) for the teacher
$assigned_classes = [];
try {
    $stmt = $pdo->prepare("
        SELECT 
            a.assignment_id, 
            s.subject_id, 
            s.subject_name, 
            sec.section_id, 
            sec.section_name,
            yl.level_name,
            yl.year_level_id
        FROM tbl_teacher_assignments a
        JOIN tbl_subjects s ON a.subject_id = s.subject_id
        JOIN tbl_sections sec ON a.section_id = sec.section_id
        JOIN tbl_yearlevels yl ON sec.year_level_id = yl.year_level_id
        WHERE a.teacher_account_id = ?
        ORDER BY yl.year_level_id, s.subject_name, sec.section_name
    ");
    $stmt->execute([$teacher_id]);
    $assigned_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
}

// Group assigned classes by year level and subject
$grouped_classes = [];
foreach ($assigned_classes as $class) {
    $year_level_id = $class['year_level_id'];
    $subject_id = $class['subject_id'];
    
    if (!isset($grouped_classes[$year_level_id])) {
        $grouped_classes[$year_level_id] = [
            'level_name' => $class['level_name'],
            'subjects' => []
        ];
    }
    
    if (!isset($grouped_classes[$year_level_id]['subjects'][$subject_id])) {
        $grouped_classes[$year_level_id]['subjects'][$subject_id] = [
            'subject_name' => $class['subject_name'],
            'sections' => []
        ];
    }
    
    $grouped_classes[$year_level_id]['subjects'][$subject_id]['sections'][] = [
        'section_id' => $class['section_id'],
        'section_name' => $class['section_name']
    ];
}

// Get activities posted by this teacher
$teacher_activities = [];
try {
    $stmt = $pdo->prepare("
        SELECT a.*, yl.level_name, s.section_name, sub.subject_name
        FROM tbl_teacher_activities a
        JOIN tbl_yearlevels yl ON a.year_level_id = yl.year_level_id
        LEFT JOIN tbl_sections s ON a.section_id = s.section_id
        JOIN tbl_subjects sub ON a.subject_id = sub.subject_id
        WHERE a.teacher_account_id = ?
        ORDER BY a.created_at DESC
    ");
    $stmt->execute([$teacher_id]);
    $teacher_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Silently fail if activities can't be loaded
}

// Get comments and submissions for each activity
$activity_comments = [];
$activity_submissions = [];
$submission_counts = [];
try {
    $comments_table_exists = $pdo->query("SHOW TABLES LIKE 'tbl_activity_comments'")->rowCount() > 0;
    
    if ($comments_table_exists) {
        foreach ($teacher_activities as $activity) {
            // Get regular comments (excluding submissions)
            $stmt = $pdo->prepare("
                SELECT c.*, 
                       CONCAT(acc.first_name, ' ', acc.last_name) as student_name,
                       st.year_level_id,
                       yl.level_name,
                       sec.section_name
                FROM tbl_activity_comments c
                JOIN tbl_students st ON c.student_id = st.student_id
                JOIN tbl_accounts acc ON st.account_id = acc.account_id
                JOIN tbl_yearlevels yl ON st.year_level_id = yl.year_level_id
                LEFT JOIN tbl_sections sec ON st.section_id = sec.section_id
                WHERE c.activity_id = ? AND c.comment_text != 'Assignment submitted'
                ORDER BY c.created_at DESC
            ");
            $stmt->execute([$activity['activity_id']]);
            $activity_comments[$activity['activity_id']] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get submissions separately
            $stmt = $pdo->prepare("
                SELECT c.*, 
                       CONCAT(acc.first_name, ' ', acc.last_name) as student_name,
                       st.year_level_id,
                       yl.level_name,
                       sec.section_name
                FROM tbl_activity_comments c
                JOIN tbl_students st ON c.student_id = st.student_id
                JOIN tbl_accounts acc ON st.account_id = acc.account_id
                JOIN tbl_yearlevels yl ON st.year_level_id = yl.year_level_id
                LEFT JOIN tbl_sections sec ON st.section_id = sec.section_id
                WHERE c.activity_id = ? AND c.comment_text = 'Assignment submitted'
                ORDER BY c.created_at DESC
            ");
            $stmt->execute([$activity['activity_id']]);
            $activity_submissions[$activity['activity_id']] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get submission count
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as submission_count 
                FROM tbl_activity_comments 
                WHERE activity_id = ? AND comment_text = 'Assignment submitted'
            ");
            $stmt->execute([$activity['activity_id']]);
            $count_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $submission_counts[$activity['activity_id']] = $count_data['submission_count'];
        }
    }
} catch (PDOException $e) {
    // Silently fail if comments can't be loaded
}

// Handle form submission for creating activities
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $year_level_id = (int)$_POST['year_level_id'];
    $section_id = !empty($_POST['section_id']) ? (int)$_POST['section_id'] : null;
    $subject_id = (int)$_POST['subject_id'];
    $activity_type = $_POST['activity_type'];
    $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
    $points = !empty($_POST['points']) ? (int)$_POST['points'] : null;
    
    // Validate inputs
    if (empty($title) || empty($description) || empty($year_level_id) || empty($subject_id)) {
        $error = "Please fill in all required fields.";
    } else {
        // Verify the teacher is assigned to this subject and section
        $is_assigned = false;
        
        // If section is not specified (All Sections), check if teacher is assigned to any section for this subject
        if ($section_id === null) {
            foreach ($assigned_classes as $class) {
                if ($class['subject_id'] == $subject_id && $class['year_level_id'] == $year_level_id) {
                    $is_assigned = true;
                    break;
                }
            }
        } 
        // If section is specified, check if teacher is assigned to that specific section
        else {
            foreach ($assigned_classes as $class) {
                if ($class['subject_id'] == $subject_id && 
                    $class['section_id'] == $section_id && 
                    $class['year_level_id'] == $year_level_id) {
                    $is_assigned = true;
                    break;
                }
            }
        }
        
        if (!$is_assigned) {
            $error = "You are not assigned to teach this subject or section.";
        } else {
            // Handle file upload
            $attachment = null;
            if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/teacher_activities/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_ext = pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION);
                $file_name = uniqid() . '_' . time() . '.' . $file_ext;
                $file_path = $upload_dir . $file_name;
                
                if (move_uploaded_file($_FILES['attachment']['tmp_name'], $file_path)) {
                    $attachment = $file_path;
                } else {
                    $error = "Failed to upload file.";
                }
            }
            
            if (empty($error)) {
                try {
                    // Check if the table exists, if not create it
                    $table_exists = $pdo->query("SHOW TABLES LIKE 'tbl_teacher_activities'")->rowCount() > 0;

                    if ($table_exists) {
                        // Check if the subject_id column exists
                        $columns = $pdo->query("SHOW COLUMNS FROM tbl_teacher_activities");
                        $column_names = array();
                        while ($col = $columns->fetch(PDO::FETCH_ASSOC)) {
                            $column_names[] = $col['Field'];
                        }
                        
                        // Add missing columns if they don't exist
                        if (!in_array('subject_id', $column_names)) {
                            $pdo->exec("ALTER TABLE tbl_teacher_activities ADD COLUMN subject_id INT UNSIGNED NOT NULL AFTER section_id");
                            $pdo->exec("ALTER TABLE tbl_teacher_activities ADD FOREIGN KEY (subject_id) REFERENCES tbl_subjects(subject_id) ON DELETE CASCADE");
                        }
                        
                        if (!in_array('due_date', $column_names)) {
                            $pdo->exec("ALTER TABLE tbl_teacher_activities ADD COLUMN due_date DATETIME NULL AFTER attachment");
                        }
                        
                        if (!in_array('points', $column_names)) {
                            $pdo->exec("ALTER TABLE tbl_teacher_activities ADD COLUMN points INT UNSIGNED NULL AFTER due_date");
                        }
                    } else {
                        // Create the table if it doesn't exist
                        $pdo->exec("
                            CREATE TABLE tbl_teacher_activities (
                                activity_id INT AUTO_INCREMENT PRIMARY KEY,
                                teacher_account_id INT UNSIGNED NOT NULL,
                                year_level_id INT UNSIGNED NOT NULL,
                                section_id INT UNSIGNED NULL,
                                subject_id INT UNSIGNED NOT NULL,
                                activity_type ENUM('assignment', 'activity', 'reviewer', 'announcement') DEFAULT 'assignment',
                                title VARCHAR(200) NOT NULL,
                                description TEXT NOT NULL,
                                attachment VARCHAR(255) DEFAULT NULL,
                                due_date DATETIME NULL,
                                points INT UNSIGNED NULL,
                                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                                FOREIGN KEY (teacher_account_id) REFERENCES tbl_accounts(account_id) ON DELETE CASCADE,
                                FOREIGN KEY (year_level_id) REFERENCES tbl_yearlevels(year_level_id) ON DELETE CASCADE,
                                FOREIGN KEY (section_id) REFERENCES tbl_sections(section_id) ON DELETE SET NULL,
                                FOREIGN KEY (subject_id) REFERENCES tbl_subjects(subject_id) ON DELETE CASCADE
                            )
                        ");
                    }
                    
                    // Insert into database
                    $stmt = $pdo->prepare("
                        INSERT INTO tbl_teacher_activities 
                        (teacher_account_id, year_level_id, section_id, subject_id, title, description, attachment, activity_type, due_date, points, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    
                    $stmt->execute([
                        $teacher_id, 
                        $year_level_id, 
                        $section_id, 
                        $subject_id,
                        $title, 
                        $description, 
                        $attachment,
                        $activity_type,
                        $due_date,
                        $points
                    ]);
                    
                    $message = "Activity posted successfully!";
                    
                    // Reset form values
                    $title = $description = '';
                    $year_level_id = $subject_id = $section_id = '';
                    $activity_type = 'assignment';
                    $due_date = $points = '';
                    
                } catch (PDOException $e) {
                    $error = "Database error: " . $e->getMessage();
                }
            }
        }
    }
}

// Handle grade submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_grade'])) {
    $comment_id = (int)$_POST['comment_id'];
    $grade = !empty($_POST['grade']) ? (float)$_POST['grade'] : null;
    $max_points = !empty($_POST['max_points']) ? (int)$_POST['max_points'] : null;
    $feedback = trim($_POST['feedback']);
    
    try {
        // Check if the grade columns exist in the comments table
        $columns = $pdo->query("SHOW COLUMNS FROM tbl_activity_comments");
        $column_names = array();
        while ($col = $columns->fetch(PDO::FETCH_ASSOC)) {
            $column_names[] = $col['Field'];
        }
        
        // Add grade columns if they don't exist
        if (!in_array('grade', $column_names)) {
            $pdo->exec("ALTER TABLE tbl_activity_comments 
                ADD COLUMN grade DECIMAL(5,2) NULL AFTER file_path,
                ADD COLUMN graded_at DATETIME NULL AFTER grade,
                ADD COLUMN graded_by INT UNSIGNED NULL AFTER graded_at,
                ADD COLUMN feedback TEXT NULL AFTER grade,
                ADD COLUMN max_points INT UNSIGNED NULL AFTER grade");
                
            $pdo->exec("ALTER TABLE tbl_activity_comments
                ADD CONSTRAINT fk_comment_grader 
                FOREIGN KEY (graded_by) REFERENCES tbl_accounts(account_id) 
                ON DELETE SET NULL");
        }
        
        $stmt = $pdo->prepare("
            UPDATE tbl_activity_comments 
            SET grade = ?, max_points = ?, feedback = ?, graded_by = ?, graded_at = NOW()
            WHERE comment_id = ?
        ");
        $stmt->execute([$grade, $max_points, $feedback, $teacher_id, $comment_id]);
        
        $_SESSION['success_message'] = "Grade submitted successfully!";
        header("Location: teacher_activity.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Error submitting grade: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Upload Activity</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --accent: #1abc9c;
            --light: #ecf0f1;
            --dark: #34495e;
            --success: #2ecc71;
            --warning: #f39c12;
            --danger: #e74c3c;
            --text-light: #7f8c8d;
            --shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --radius: 10px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: #333;
            line-height: 1.6;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }

        /* Mobile First Layout */
        .app-container {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* Header Styles */
        .app-header {
            background: var(--primary);
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo {
            font-size: 1.5rem;
            font-weight: bold;
        }

        .mobile-menu-btn {
            background: none;
            border: none;
            color: white;
            font-size: 1.2rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 5px;
            transition: background 0.3s;
        }

        .mobile-menu-btn:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .user-info-mobile {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--secondary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.1rem;
        }

        /* Main Content Area */
        .main-content {
            display: flex;
            flex: 1;
        }

        /* Sidebar - Hidden on mobile by default */
        .sidebar {
            width: 250px;
            background: var(--primary);
            color: white;
            transition: transform 0.3s ease;
            box-shadow: var(--shadow);
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 99;
            transform: translateX(-100%);
        }

        .sidebar.active {
            transform: translateX(0);
        }

        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.2);
        }

        .sidebar-menu {
            list-style: none;
            padding: 15px 0;
            margin: 0;
        }

        .sidebar-menu li {
            margin-bottom: 5px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }

        .sidebar-menu a:hover, .sidebar-menu a.active {
            background: rgba(0, 0, 0, 0.2);
            color: white;
            border-left: 3px solid var(--accent);
        }

        .sidebar-menu i {
            width: 25px;
            text-align: center;
            margin-right: 10px;
            font-size: 1.1rem;
        }

        /* Content Area */
        .content-area {
            flex: 1;
            padding: 20px;
            width: 100%;
            transition: margin-left 0.3s ease;
        }

        .content-area.sidebar-open {
            margin-left: 250px;
        }

        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, var(--secondary), var(--primary));
            color: white;
            padding: 20px;
            border-radius: var(--radius);
            margin-bottom: 25px;
            box-shadow: var(--shadow);
        }

        .welcome-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .welcome-text h1 {
            font-size: 1.8rem;
            margin-bottom: 10px;
        }

        .welcome-icon {
            font-size: 3rem;
            opacity: 0.8;
        }

        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }

        /* Card Styles */
        .card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            transition: transform 0.3s, box-shadow 0.3s;
            overflow: hidden;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .card-header {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
        }

        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 1.5rem;
        }

        .card-icon.blue {
            background: #e3f2fd;
            color: var(--secondary);
        }

        .card-icon.green {
            background: #e8f5e9;
            color: var(--accent);
        }

        .card-icon.purple {
            background: #f3e5f5;
            color: #9c27b0;
        }

        .card-icon.cyan {
            background: #e0f7fa;
            color: #00bcd4;
        }

        .card-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .card-subtitle {
            font-size: 0.9rem;
            color: var(--text-light);
        }

        .card-body {
            padding: 20px;
        }

        .metric {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }

        .metric-label {
            color: var(--text-light);
        }

        .metric-value {
            font-weight: 600;
            color: var(--primary);
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: var(--light);
            font-weight: 600;
            color: var(--primary);
        }

        /* Badge Styles */
        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-success {
            background: var(--success);
            color: white;
        }

        .badge-warning {
            background: var(--warning);
            color: white;
        }

        .badge-danger {
            background: var(--danger);
            color: white;
        }

        /* Form Styles */
        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-top: 10px;
        }

        .form-control, .form-select {
            padding: 10px;
            border-radius: 6px;
            border: 1px solid #ddd;
            margin-top: 5px;
            font-size: 14px;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--secondary);
            box-shadow: 0 0 4px rgba(52,152,219,0.3);
        }

        /* Button Styles */
        .btn-primary {
            background-color: var(--secondary);
            border-color: var(--secondary);
        }

        .btn-primary:hover {
            background-color: #2980b9;
            border-color: #2980b9;
        }

        .btn-success {
            background-color: var(--accent);
            border-color: var(--accent);
        }

        .btn-success:hover {
            background-color: #16a085;
            border-color: #16a085;
        }

        .btn-danger {
            background-color: #e74c3c;
            border-color: #e74c3c;
        }

        .btn-danger:hover {
            background-color: #c0392b;
            border-color: #c0392b;
        }

        /* Alert Styles */
        .alert {
            border-radius: var(--radius);
            border: none;
        }

        .alert-success {
            background-color: #d4edda;
            border-color: #c3e6cb;
            color: #155724;
        }

        .alert-danger {
            background-color: #f8d7da;
            border-color: #f5c6cb;
            color: #721c24;
        }

        .alert-info {
            background-color: #d1ecf1;
            border-color: #bee5eb;
            color: #0c5460;
        }

        .alert-warning {
            background-color: #fff3cd;
            border-color: #ffeaa7;
            color: #856404;
        }

        /* Submenu Styles */
        .submenu {
            display: none;
            list-style: none;
            padding-left: 20px;
        }

        .has-submenu > a::after {
            content: "▸";
            float: right;
        }

        .has-submenu.open > a::after {
            content: "▾";
        }

        .has-submenu.open .submenu {
            display: block;
        }

        /* Mobile Overlay */
        .mobile-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 98;
            display: none;
        }

        /* Hidden Class */
        .hidden {
            display: none;
        }

        /* Activity Cards */
        .activity-card {
            border: 1px solid #dee2e6;
            border-radius: var(--radius);
            padding: 15px;
            margin-bottom: 15px;
            background: #fff;
        }

        .activity-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .activity-title {
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .activity-meta {
            font-size: 0.9rem;
            color: #6c757d;
            margin-bottom: 10px;
        }

        .activity-description {
            margin-bottom: 15px;
        }

        .activity-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid #dee2e6;
            padding-top: 10px;
            margin-top: 10px;
        }

        .activity-type {
            background: var(--secondary);
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
        }

        .attachment-link {
            color: var(--accent);
            text-decoration: none;
        }

        .attachment-link:hover {
            text-decoration: underline;
        }

        /* Comment Section */
        .comment-section {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #dee2e6;
        }

        .comment {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
        }

        .comment-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }

        .comment-author {
            font-weight: 500;
            font-size: 0.9rem;
        }

        .comment-meta {
            font-size: 0.8rem;
            color: #6c757d;
        }

        .comment-text {
            font-size: 0.9rem;
            line-height: 1.4;
        }

        /* Grading Section */
        .grading-section {
            margin-top: 20px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid var(--secondary);
        }
        
        .grade-display {
            font-size: 18px;
            font-weight: bold;
            color: var(--secondary);
        }
        
        .grade-form {
            margin-top: 15px;
            padding: 15px;
            background-color: white;
            border-radius: 8px;
            border: 1px solid #dee2e6;
        }
        
        .graded-badge {
            background-color: var(--accent);
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }

        /* NEW STYLES FOR SUBMISSIONS */
        .submission-badge {
            background-color: #28a745;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .comment-badge {
            background-color: #17a2b8;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .submission-item {
            border-left: 4px solid #28a745;
            background-color: #f8fff9;
        }
        
        .comment-item {
            border-left: 4px solid #17a2b8;
            background-color: #f8fdff;
        }
        
        .collapse-section {
            cursor: pointer;
            padding: 12px 15px;
            border-radius: var(--radius);
            border: 1px solid #dee2e6;
            transition: background-color 0.3s;
        }
        
        .collapse-section:hover {
            background-color: #f8f9fa;
        }

        /* Class Sections */
        .class-section {
            border: 1px solid #dee2e6;
            border-radius: var(--radius);
            background: #fff;
            padding: 15px;
            margin-bottom: 10px;
        }

        /* Responsive Design - Tablet */
        @media (min-width: 768px) {
            .dashboard-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .welcome-text h1 {
                font-size: 2rem;
            }
            
            .welcome-icon {
                font-size: 4rem;
            }
            
            .user-info-mobile .user-name {
                display: block;
            }
        }

        /* Responsive Design - Desktop */
        @media (min-width: 992px) {
            .app-container {
                flex-direction: row;
            }
            
            .sidebar {
                position: relative;
                transform: translateX(0);
                height: 100vh;
            }
            
            .mobile-menu-btn {
                display: none;
            }
            
            .mobile-overlay {
                display: none !important;
            }
            
            .content-area {
                margin-left: 0;
                width: calc(100% - 250px);
            }
            
            .dashboard-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .app-header {
                display: none;
            }
            
            .main-content {
                display: flex;
            }
        }

        /* Responsive Design - Large Desktop */
        @media (min-width: 1200px) {
            .dashboard-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        /* Extra Small Devices */
        @media (max-width: 576px) {
            .content-area {
                padding: 15px 10px;
            }
            
            .welcome-banner {
                padding: 15px;
            }
            
            .welcome-content {
                flex-direction: column;
                text-align: center;
            }
            
            .welcome-icon {
                margin-top: 10px;
                font-size: 2.5rem;
            }
            
            .card-header {
                flex-direction: column;
                text-align: center;
            }
            
            .card-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .metric {
                flex-direction: column;
            }
            
            .metric-value {
                margin-top: 5px;
            }
            
            .activity-header {
                flex-direction: column;
            }
            
            .activity-footer {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .comment-header {
                flex-direction: column;
            }
        }

        /* Touch Device Optimizations */
        @media (hover: none) and (pointer: coarse) {
            .card:hover {
                transform: none;
            }
            
            .sidebar-menu a {
                padding: 15px 20px;
            }
            
            button, .btn {
                min-height: 44px;
            }
        }

        /* Animation */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .fade-in {
            animation: fadeIn 0.5s ease-in-out;
        }

        /* Alert Notifications */
        .alert-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
            animation: slideIn 0.5s forwards, fadeOut 0.5s forwards 3s;
            max-width: 400px;
        }

        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; visibility: hidden; }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Mobile Header -->
        <header class="app-header">
            <div class="header-left">
                <button class="mobile-menu-btn" id="mobileMenuBtn">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="logo">EduTrack</div>
            </div>
            <div class="user-info-mobile">
                <div class="user-avatar"><?= htmlspecialchars(substr($teacher_name,0,1)) ?></div>
                <div class="user-name"><?= htmlspecialchars(explode(" ", $teacher_name)[0]) ?></div>
            </div>
        </header>

        <!-- Mobile Overlay -->
        <div class="mobile-overlay" id="mobileOverlay"></div>

        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <h4><i class="fas fa-graduation-cap"></i> EduTrack</h4>
                <p class="mb-0">Teacher Portal</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="teacher_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li class="has-submenu">
                    <a href="#"><i class="fas fa-book"></i> My Classes</a>
                    <ul class="submenu">
                        <?php foreach ($assigned_classes as $class): ?>
                            <li>
                                <a href="teacher_dashboard.php?view_class=1&subject_id=<?= $class['subject_id'] ?>&section_id=<?= $class['section_id'] ?>">
                                    <i class="fas fa-graduation-cap"></i> 
                                    <?= htmlspecialchars($class['subject_name']) ?> - 
                                    <?= htmlspecialchars($class['level_name']) ?> 
                                    <?= htmlspecialchars($class['section_name']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </li>
                <li><a href="teacher_spreadsheet.php"><i class="fas fa-chart-bar"></i> Class Record</a></li>
                <li><a href="teacher_activity.php" class="active"><i class="fas fa-tasks"></i> Upload Activity</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="feedbacks.php"><i class="fas fa-comment-dots"></i> Feedback</a></li>
                <li><a href="index.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="content-area" id="contentArea">
                <!-- Welcome Banner -->
                <div class="welcome-banner">
                    <div class="welcome-content">
                        <div class="welcome-text">
                            <h1>Create Activities, <?= htmlspecialchars(explode(" ", $teacher_name)[0]) ?>!</h1>
                            <p>Post assignments, activities, reviewers, or announcements for your classes.</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                    </div>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success alert-notification alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-notification alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success alert-notification alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i> <?php 
                        echo $_SESSION['success_message']; 
                        unset($_SESSION['success_message']);
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error_message'])): ?>
                    <div class="alert alert-danger alert-notification alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i> <?php 
                        echo $_SESSION['error_message']; 
                        unset($_SESSION['error_message']);
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <div class="row">
                    <!-- Create Activity Form -->
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon blue">
                                    <i class="fas fa-plus-circle"></i>
                                </div>
                                <div>
                                    <div class="card-title">Create New Activity</div>
                                    <div class="card-subtitle">Post assignments, activities, or announcements</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php if (empty($assigned_classes)): ?>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i> You haven't been assigned to any classes yet. Please contact the administrator.
                                    </div>
                                <?php else: ?>
                                    <form action="teacher_activity.php" method="POST" enctype="multipart/form-data">
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="activity_type">Activity Type</label>
                                                <select id="activity_type" name="activity_type" class="form-select" required>
                                                    <option value="assignment" <?php echo (isset($activity_type) && $activity_type === 'assignment') ? 'selected' : ''; ?>>Assignment</option>
                                                    <option value="activity" <?php echo (isset($activity_type) && $activity_type === 'activity') ? 'selected' : ''; ?>>Activity</option>
                                                    <option value="reviewer" <?php echo (isset($activity_type) && $activity_type === 'reviewer') ? 'selected' : ''; ?>>Reviewer</option>
                                                    <option value="announcement" <?php echo (isset($activity_type) && $activity_type === 'announcement') ? 'selected' : ''; ?>>Announcement</option>
                                                </select>
                                            </div>
                                            
                                            <div class="col-md-6">
                                                <label class="form-label" for="year_level_id">Grade Level</label>
                                                <select id="year_level_id" name="year_level_id" class="form-select" required>
                                                    <option value="">Select Grade Level</option>
                                                    <?php foreach ($grouped_classes as $year_id => $year_data): ?>
                                                        <option value="<?php echo $year_id; ?>" 
                                                            <?php echo (isset($year_level_id) && $year_level_id == $year_id) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($year_data['level_name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="subject_id">Subject</label>
                                                <select id="subject_id" name="subject_id" class="form-select" required>
                                                    <option value="">Select Subject</option>
                                                    <?php if (isset($year_level_id) && isset($grouped_classes[$year_level_id])): ?>
                                                        <?php foreach ($grouped_classes[$year_level_id]['subjects'] as $subject_id_val => $subject_data): ?>
                                                            <option value="<?php echo $subject_id_val; ?>" 
                                                                <?php echo (isset($subject_id) && $subject_id == $subject_id_val) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($subject_data['subject_name']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </select>
                                            </div>
                                            
                                            <div class="col-md-6">
                                                <label class="form-label" for="section_id">Section (Optional)</label>
                                                <select id="section_id" name="section_id" class="form-select">
                                                    <option value="">All Sections</option>
                                                    <?php if (isset($year_level_id) && isset($subject_id) && 
                                                             isset($grouped_classes[$year_level_id]['subjects'][$subject_id])): ?>
                                                        <?php foreach ($grouped_classes[$year_level_id]['subjects'][$subject_id]['sections'] as $section): ?>
                                                            <option value="<?php echo $section['section_id']; ?>" 
                                                                <?php echo (isset($section_id) && $section_id == $section['section_id']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($section['section_name']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="row mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="due_date">Due Date (Optional)</label>
                                                <input type="datetime-local" id="due_date" name="due_date" class="form-control" 
                                                       value="<?php echo isset($due_date) ? htmlspecialchars($due_date) : ''; ?>">
                                            </div>
                                            
                                            <div class="col-md-6">
                                                <label class="form-label" for="points">Max Points (Optional)</label>
                                                <input type="number" id="points" name="points" class="form-control" min="0" 
                                                       value="<?php echo isset($points) ? htmlspecialchars($points) : '100'; ?>">
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label" for="title">Title</label>
                                            <input type="text" id="title" name="title" class="form-control" 
                                                   value="<?php echo isset($title) ? htmlspecialchars($title) : ''; ?>" required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label" for="description">Description</label>
                                            <textarea id="description" name="description" class="form-control" rows="5" required><?php echo isset($description) ? htmlspecialchars($description) : ''; ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label" for="attachment">Attachment (Optional)</label>
                                            <input type="file" id="attachment" name="attachment" class="form-control">
                                        </div>
                                        
                                        <div class="d-flex gap-2 mt-4">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-plus me-1"></i> Create Activity
                                            </button>
                                            <button type="reset" class="btn btn-outline-secondary">Clear Form</button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Your Classes -->
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon green">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="card-title">Your Classes</div>
                                    <div class="card-subtitle">Assigned subjects and sections</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php foreach ($grouped_classes as $year_id => $year_data): ?>
                                    <h6 class="mt-3 mb-2 text-muted">
                                        <?php echo htmlspecialchars($year_data['level_name']); ?>
                                    </h6>
                                    
                                    <?php foreach ($year_data['subjects'] as $subject_id_val => $subject_data): ?>
                                        <div class="class-section mb-2">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($subject_data['subject_name']); ?></h6>
                                            <p class="mb-1 small text-muted">
                                                Sections:
                                                <?php foreach ($subject_data['sections'] as $index => $section): ?>
                                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($section['section_name']); ?></span>
                                                    <?php if ($index < count($subject_data['sections']) - 1): ?>, <?php endif; ?>
                                                <?php endforeach; ?>
                                            </p>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Student Submissions & Comments Section -->
                <?php if (!empty($teacher_activities)): ?>
                <div class="card mt-4">
                    <div class="card-header">
                        <div class="card-icon purple">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <div>
                            <div class="card-title">Student Submissions & Comments</div>
                            <div class="card-subtitle">Review and grade student work</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php 
                        $has_content = false;
                        foreach ($teacher_activities as $activity): 
                            $has_submissions = isset($activity_submissions[$activity['activity_id']]) && count($activity_submissions[$activity['activity_id']]) > 0;
                            $has_comments = isset($activity_comments[$activity['activity_id']]) && count($activity_comments[$activity['activity_id']]) > 0;
                            
                            if ($has_submissions || $has_comments): 
                                $has_content = true;
                        ?>
                            <div class="activity-card mb-4">
                                <div class="activity-header">
                                    <div>
                                        <h5 class="activity-title"><?php echo htmlspecialchars($activity['title']); ?></h5>
                                        <div class="activity-meta">
                                            <span>
                                                <?php echo htmlspecialchars($activity['subject_name']); ?> | 
                                                <?php echo htmlspecialchars($activity['level_name']); ?>
                                                <?php if (!empty($activity['section_name'])): ?>
                                                    - Section <?php echo htmlspecialchars($activity['section_name']); ?>
                                                <?php else: ?>
                                                    (All Sections)
                                                <?php endif; ?>
                                            </span>
                                            <span><?php echo date('M j, Y g:i A', strtotime($activity['created_at'])); ?></span>
                                        </div>
                                    </div>
                                    <span class="activity-type"><?php echo ucfirst($activity['activity_type']); ?></span>
                                </div>
                                
                                <div class="activity-description">
                                    <?php echo nl2br(htmlspecialchars($activity['description'])); ?>
                                </div>
                                
                                <!-- Submissions Section -->
                                <?php if ($has_submissions): ?>
                                    <div class="submission-section mt-3">
                                        <div class="collapse-section d-flex justify-content-between align-items-center" 
                                             data-bs-toggle="collapse" 
                                             data-bs-target="#submissions-<?php echo $activity['activity_id']; ?>">
                                            <h6 class="mb-0">
                                                <i class="fas fa-file-upload text-success me-2"></i>
                                                Submissions 
                                                <span class="submission-badge ms-2">
                                                    <?php echo $submission_counts[$activity['activity_id']]; ?> submitted
                                                </span>
                                            </h6>
                                            <i class="fas fa-chevron-down"></i>
                                        </div>
                                        
                                        <div class="collapse mt-2" id="submissions-<?php echo $activity['activity_id']; ?>">
                                            <?php foreach ($activity_submissions[$activity['activity_id']] as $submission): ?>
                                                <div class="comment submission-item mb-3">
                                                    <div class="comment-header">
                                                        <div>
                                                            <span class="comment-author"><?php echo htmlspecialchars($submission['student_name']); ?></span>
                                                            <span class="comment-meta">
                                                                (<?php echo htmlspecialchars($submission['level_name']); ?>
                                                                <?php if (!empty($submission['section_name'])): ?>
                                                                    - Section <?php echo htmlspecialchars($submission['section_name']); ?>
                                                                <?php endif; ?>)
                                                            </span>
                                                        </div>
                                                        <div>
                                                            <?php if (!empty($submission['grade'])): ?>
                                                                <span class="graded-badge">Graded: <?php echo $submission['grade']; ?>/<?php echo $submission['max_points'] ? $submission['max_points'] : '100'; ?></span>
                                                            <?php else: ?>
                                                                <span class="badge bg-warning">Pending Grade</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    
                                                    <?php if (!empty($submission['file_path'])): ?>
                                                        <div class="mt-2">
                                                            <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" class="attachment-link" target="_blank">
                                                                <i class="fas fa-download me-1"></i>
                                                                Download Submitted File
                                                            </a>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <!-- Grading Section -->
                                                    <div class="grading-section">
                                                        <?php if (!empty($submission['grade'])): ?>
                                                            <div class="grade-display">
                                                                Grade: <?php echo $submission['grade']; ?>/<?php echo $submission['max_points'] ? $submission['max_points'] : '100'; ?>
                                                            </div>
                                                            <?php if (!empty($submission['feedback'])): ?>
                                                                <div class="feedback mt-2">
                                                                    <strong>Feedback:</strong>
                                                                    <?php echo nl2br(htmlspecialchars($submission['feedback'])); ?>
                                                                </div>
                                                            <?php endif; ?>
                                                            <small class="text-muted">
                                                                Graded on <?php echo date('M j, Y g:i A', strtotime($submission['graded_at'])); ?>
                                                            </small>
                                                        <?php endif; ?>
                                                        
                                                        <!-- Grade Form -->
                                                        <div class="grade-form">
                                                            <form method="POST">
                                                                <input type="hidden" name="comment_id" value="<?php echo $submission['comment_id']; ?>">
                                                                <div class="row">
                                                                    <div class="col-md-3">
                                                                        <div class="mb-3">
                                                                            <label class="form-label" for="grade-<?php echo $submission['comment_id']; ?>">Grade</label>
                                                                            <input type="number" id="grade-<?php echo $submission['comment_id']; ?>" name="grade" 
                                                                                   class="form-control" min="0" max="100" step="0.01" 
                                                                                   value="<?php echo !empty($submission['grade']) ? $submission['grade'] : ''; ?>" required>
                                                                        </div>
                                                                    </div>
                                                                    <div class="col-md-3">
                                                                        <div class="mb-3">
                                                                            <label class="form-label" for="max_points-<?php echo $submission['comment_id']; ?>">Max Points</label>
                                                                            <input type="number" id="max_points-<?php echo $submission['comment_id']; ?>" name="max_points" 
                                                                                   class="form-control" min="1" value="<?php echo !empty($submission['max_points']) ? $submission['max_points'] : '100'; ?>" required>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label" for="feedback-<?php echo $submission['comment_id']; ?>">Feedback</label>
                                                                    <textarea id="feedback-<?php echo $submission['comment_id']; ?>" name="feedback" class="form-control" rows="3"><?php echo !empty($submission['feedback']) ? htmlspecialchars($submission['feedback']) : ''; ?></textarea>
                                                                </div>
                                                                <button type="submit" name="submit_grade" class="btn btn-primary">
                                                                    <i class="fas fa-check me-1"></i> Submit Grade
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="comment-date text-muted small mt-2">
                                                        Submitted on <?php echo date('M j, Y g:i A', strtotime($submission['created_at'])); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Comments Section -->
                                <?php if ($has_comments): ?>
                                    <div class="comment-section mt-3">
                                        <div class="collapse-section d-flex justify-content-between align-items-center" 
                                             data-bs-toggle="collapse" 
                                             data-bs-target="#comments-<?php echo $activity['activity_id']; ?>">
                                            <h6 class="mb-0">
                                                <i class="fas fa-comments text-info me-2"></i>
                                                Comments 
                                                <span class="comment-badge ms-2">
                                                    <?php echo count($activity_comments[$activity['activity_id']]); ?> comments
                                                </span>
                                            </h6>
                                            <i class="fas fa-chevron-down"></i>
                                        </div>
                                        
                                        <div class="collapse mt-2" id="comments-<?php echo $activity['activity_id']; ?>">
                                            <?php foreach ($activity_comments[$activity['activity_id']] as $comment): ?>
                                                <div class="comment comment-item mb-3">
                                                    <div class="comment-header">
                                                        <div>
                                                            <span class="comment-author"><?php echo htmlspecialchars($comment['student_name']); ?></span>
                                                            <span class="comment-meta">
                                                                (<?php echo htmlspecialchars($comment['level_name']); ?>
                                                                <?php if (!empty($comment['section_name'])): ?>
                                                                    - Section <?php echo htmlspecialchars($comment['section_name']); ?>
                                                                <?php endif; ?>)
                                                            </span>
                                                        </div>
                                                        <span class="comment-type"><?php echo ucfirst($comment['comment_type']); ?></span>
                                                    </div>
                                                    <div class="comment-text">
                                                        <?php echo nl2br(htmlspecialchars($comment['comment_text'])); ?>
                                                    </div>
                                                    <?php if (!empty($comment['file_path'])): ?>
                                                        <div class="mt-2">
                                                            <a href="<?php echo htmlspecialchars($comment['file_path']); ?>" class="attachment-link" target="_blank">
                                                                <i class="fas fa-download me-1"></i>
                                                                Download Attached File
                                                            </a>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div class="comment-date text-muted small mt-2">
                                                        Posted on <?php echo date('M j, Y g:i A', strtotime($comment['created_at'])); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php 
                            endif;
                        endforeach; 
                        
                        if (!$has_content): 
                        ?>
                            <div class="text-center py-4">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No student submissions or comments yet for your activities.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Mobile menu functionality
            const mobileMenuBtn = document.getElementById('mobileMenuBtn');
            const sidebar = document.getElementById('sidebar');
            const mobileOverlay = document.getElementById('mobileOverlay');
            const contentArea = document.getElementById('contentArea');
            
            if (mobileMenuBtn && sidebar) {
                mobileMenuBtn.addEventListener('click', function() {
                    sidebar.classList.toggle('active');
                    mobileOverlay.style.display = sidebar.classList.contains('active') ? 'block' : 'none';
                    contentArea.classList.toggle('sidebar-open');
                });
                
                mobileOverlay.addEventListener('click', function() {
                    sidebar.classList.remove('active');
                    mobileOverlay.style.display = 'none';
                    contentArea.classList.remove('sidebar-open');
                });
            }
            
            // Close mobile menu when clicking on menu items
            const menuItems = document.querySelectorAll('.sidebar-menu a');
            menuItems.forEach(item => {
                item.addEventListener('click', function() {
                    if (window.innerWidth < 992) {
                        sidebar.classList.remove('active');
                        mobileOverlay.style.display = 'none';
                        contentArea.classList.remove('sidebar-open');
                    }
                });
            });
            
            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 992) {
                    sidebar.classList.remove('active');
                    mobileOverlay.style.display = 'none';
                    contentArea.classList.remove('sidebar-open');
                }
            });

            // Update subjects when year level changes
            document.getElementById('year_level_id').addEventListener('change', function() {
                const yearId = this.value;
                const subjectSelect = document.getElementById('subject_id');
                const sectionSelect = document.getElementById('section_id');
                
                // Reset subjects and sections
                subjectSelect.innerHTML = '<option value="">Select Subject</option>';
                sectionSelect.innerHTML = '<option value="">All Sections</option>';
                
                if (yearId) {
                    // This would typically be done with AJAX, but for simplicity we'll reload the page
                    // In a real application, you would fetch the subjects via AJAX
                    window.location.href = 'teacher_activity.php?year_level_id=' + yearId;
                }
            });
            
            // Update sections when subject changes
            document.getElementById('subject_id').addEventListener('change', function() {
                const subjectId = this.value;
                const yearId = document.getElementById('year_level_id').value;
                const sectionSelect = document.getElementById('section_id');
                
                // Reset sections
                sectionSelect.innerHTML = '<option value="">All Sections</option>';
                
                if (subjectId && yearId) {
                    // This would typically be done with AJAX, but for simplicity we'll reload the page
                    // In a real application, you would fetch the sections via AJAX
                    window.location.href = 'teacher_activity.php?year_level_id=' + yearId + '&subject_id=' + subjectId;
                }
            });
            
            // Initialize form based on URL parameters
            const urlParams = new URLSearchParams(window.location.search);
            const yearLevelId = urlParams.get('year_level_id');
            const subjectId = urlParams.get('subject_id');
            
            if (yearLevelId) {
                document.getElementById('year_level_id').value = yearLevelId;
            }
            
            if (subjectId) {
                document.getElementById('subject_id').value = subjectId;
            }
            
            // Submenu toggle
            document.querySelectorAll('.has-submenu > a').forEach(a => {
                a.addEventListener('click', e => {
                    e.preventDefault();
                    a.parentElement.classList.toggle('open');
                });
            });
            
            // Auto-hide alerts after 5 seconds
            setTimeout(() => {
                const alerts = document.querySelectorAll('.alert-notification');
                alerts.forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });
            }, 5000);
            
            // Auto-collapse sections after 5 seconds
            setTimeout(() => {
                const collapseElements = document.querySelectorAll('.collapse.show');
                collapseElements.forEach(element => {
                    const bsCollapse = new bootstrap.Collapse(element, {
                        toggle: false
                    });
                    bsCollapse.hide();
                });
            }, 5000);
        });
    </script>
</body>
</html>