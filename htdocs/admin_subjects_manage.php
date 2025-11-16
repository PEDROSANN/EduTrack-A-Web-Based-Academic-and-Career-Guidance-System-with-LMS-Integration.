<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

require 'db_connect.php';

// Ensure only logged-in admins can access
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}
// Fetch admin details for display
$adminName = 'Administrator';
$adminInitial = 'A';
try {
    $adminStmt = $conn->prepare("SELECT first_name, last_name, username FROM tbl_accounts WHERE account_id = ?");
    $adminStmt->bind_param("i", $_SESSION['account_id']);
    $adminStmt->execute();
    $adminResult = $adminStmt->get_result();
    $adminData = $adminResult->fetch_assoc();
    
    if ($adminData) {
        $adminName = $adminData['first_name'] . ' ' . $adminData['last_name'];
        $adminInitial = strtoupper(substr($adminData['first_name'], 0, 1));
        $_SESSION['fullname'] = $adminName;
    }
} catch (Exception $e) {
    // Fallback handling
}

// Fetch all students for the dropdown
$students = $conn->query("
    SELECT s.student_id, CONCAT(a.first_name, ' ', a.last_name) AS fullname,
           yl.level_name, sec.section_name
    FROM tbl_students s
    JOIN tbl_accounts a ON s.account_id = a.account_id
    LEFT JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
    LEFT JOIN tbl_sections sec ON s.section_id = sec.section_id
    ORDER BY a.first_name, a.last_name
")->fetch_all(MYSQLI_ASSOC);
$selected_student_id = $_POST['student_id'] ?? $_GET['student_id'] ?? null;
$enrolled_subjects = [];
$available_subjects = [];
$student_info = [];
$show_available_subjects = false; // Add this flag - ONLY FOR SENIOR HIGH

if ($selected_student_id) {
    // Fetch student information including year level
    $stmt_info = $conn->prepare("
        SELECT s.student_id, CONCAT(a.first_name, ' ', a.last_name) AS fullname,
               yl.level_name, yl.year_level_id, yl.education_stage, sec.section_name
        FROM tbl_students s
        JOIN tbl_accounts a ON s.account_id = a.account_id
        LEFT JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
        LEFT JOIN tbl_sections sec ON s.section_id = sec.section_id
        WHERE s.student_id = ?
    ");
    $stmt_info->bind_param("i", $selected_student_id);
    $stmt_info->execute();
    $student_info = $stmt_info->get_result()->fetch_assoc();
    $stmt_info->close();

    // Determine if we should show available subjects (only for Senior High)
    $education_stage = $student_info['education_stage'] ?? '';
    $show_available_subjects = ($education_stage === 'Senior High');
    // Fetch enrolled subjects for selected student
    $stmt_enrolled = $conn->prepare("
        SELECT s.subject_id, s.subject_name, e.lecture_units, e.lab_units
        FROM tbl_subject_enrollments e
        JOIN tbl_subjects s ON e.subject_id = s.subject_id
        WHERE e.student_id = ?
        ORDER BY s.subject_name
    ");
    $stmt_enrolled->bind_param("i", $selected_student_id);
    $stmt_enrolled->execute();
    $enrolled_subjects = $stmt_enrolled->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_enrolled->close();

    // Fetch available subjects for selected student
    $year_level_id = $student_info['year_level_id'] ?? null;
    $education_stage = $student_info['education_stage'] ?? null;
    
        if ($show_available_subjects) {
        $year_level_id = $student_info['year_level_id'] ?? null;
        
        if ($year_level_id) {
            // For Senior High students, show all subjects for their year level
            $stmt_available = $conn->prepare("
                SELECT s.subject_id, s.subject_name
                FROM tbl_subjects s
                WHERE s.subject_id NOT IN (
                    SELECT subject_id FROM tbl_subject_enrollments WHERE student_id = ?
                )
                AND s.year_level_id = ?
                ORDER BY s.subject_name
            ");
            $stmt_available->bind_param("ii", $selected_student_id, $year_level_id);
            $stmt_available->execute();
            $available_subjects = $stmt_available->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt_available->close();
        } else {
            // If year level is not set, show all available subjects
            $stmt_available = $conn->prepare("
                SELECT s.subject_id, s.subject_name
                FROM tbl_subjects s
                WHERE s.subject_id NOT IN (
                    SELECT subject_id FROM tbl_subject_enrollments WHERE student_id = ?
                )
                ORDER BY s.subject_name
            ");
            $stmt_available->bind_param("i", $selected_student_id);
            $stmt_available->execute();
            $available_subjects = $stmt_available->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt_available->close();
        }
    }
}
// Handle subject enrollment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['enroll_subject'])) {
    $subject_id = $_POST['subject_id'];
    $student_id = $_POST['student_id_hidden'];
    
    // Check if already enrolled
    $check_stmt = $conn->prepare("SELECT * FROM tbl_subject_enrollments WHERE student_id = ? AND subject_id = ?");
    $check_stmt->bind_param("ii", $student_id, $subject_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows == 0) {
        // Get student's section_id
        $section_stmt = $conn->prepare("SELECT section_id FROM tbl_students WHERE student_id = ?");
        $section_stmt->bind_param("i", $student_id);
        $section_stmt->execute();
        $student_section = $section_stmt->get_result()->fetch_assoc();
        $section_id = $student_section['section_id'];
        $section_stmt->close();
        
        // Enroll the subject (using default values for units)
        $enroll_stmt = $conn->prepare("INSERT INTO tbl_subject_enrollments (student_id, subject_id, lecture_units, lab_units) VALUES (?, ?, 0, 0)");
        $enroll_stmt->bind_param("ii", $student_id, $subject_id);
        $enroll_stmt->execute();
        $enroll_stmt->close();
        
        // AUTO-ASSIGN TEACHER: Find a teacher assigned to this subject and section
        $teacher_assign_stmt = $conn->prepare("
            SELECT ta.teacher_account_id 
            FROM tbl_teacher_assignments ta 
            WHERE ta.subject_id = ? AND ta.section_id = ?
            LIMIT 1
        ");
        $teacher_assign_stmt->bind_param("ii", $subject_id, $section_id);
        $teacher_assign_stmt->execute();
        $teacher_result = $teacher_assign_stmt->get_result();
        
        if ($teacher_result->num_rows == 0) {
            // If no teacher is assigned, assign the first available teacher for this subject
            $find_teacher_stmt = $conn->prepare("
                SELECT ta.teacher_account_id 
                FROM tbl_teacher_assignments ta 
                WHERE ta.subject_id = ?
                LIMIT 1
            ");
            $find_teacher_stmt->bind_param("i", $subject_id);
            $find_teacher_stmt->execute();
            $available_teacher = $find_teacher_stmt->get_result()->fetch_assoc();
            $find_teacher_stmt->close();
            
            if ($available_teacher) {
                // Assign this teacher to the student's section for this subject
                $assign_teacher_stmt = $conn->prepare("
                    INSERT INTO tbl_teacher_assignments (teacher_account_id, subject_id, section_id) 
                    VALUES (?, ?, ?)
                ");
                $assign_teacher_stmt->bind_param("iii", $available_teacher['teacher_account_id'], $subject_id, $section_id);
                $assign_teacher_stmt->execute();
                $assign_teacher_stmt->close();
            } else {
                $_SESSION['warning'] = "Warning: No teacher is currently assigned to this subject. The student will be enrolled but won't appear on any teacher's dashboard until a teacher is assigned.";
            }
        }
        $teacher_assign_stmt->close();
        
        // Log the action
        $log_stmt = $conn->prepare("INSERT INTO tbl_audit_logs (account_id, action) VALUES (?, ?)");
        $log_action = "Enrolled student ID $student_id in subject ID $subject_id";
        $log_stmt->bind_param("is", $_SESSION['account_id'], $log_action);
        $log_stmt->execute();
        $log_stmt->close();
        
        // Refresh the page to show updated lists
        header("Location: admin_subjects_manage.php?student_id=".$student_id);
        exit();
    }
    $check_stmt->close();
}

// Handle subject dropping
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['drop_subject'])) {
    $subject_id = $_POST['subject_id'];
    $student_id = $_POST['student_id_hidden'];
    
    $drop_stmt = $conn->prepare("DELETE FROM tbl_subject_enrollments WHERE student_id = ? AND subject_id = ?");
    $drop_stmt->bind_param("ii", $student_id, $subject_id);
    $drop_stmt->execute();
    $drop_stmt->close();
    
    // Log the action
    $log_stmt = $conn->prepare("INSERT INTO tbl_audit_logs (account_id, action) VALUES (?, ?)");
    $log_action = "Dropped student ID $student_id from subject ID $subject_id";
    $log_stmt->bind_param("is", $_SESSION['account_id'], $log_action);
    $log_stmt->execute();
    $log_stmt->close();
    
    // Refresh the page to show updated lists
    header("Location: admin_subjects_manage.php?student_id=".$student_id);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>EduTrack - Admin Manage Student Subjects</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        .student-selector {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: var(--radius);
            padding: 15px;
            margin-bottom: 20px;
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
            
            .student-selector {
                padding: 10px;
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
                <div class="user-avatar"><?= $adminInitial ?></div>
                <div class="user-name"><?= htmlspecialchars(explode(" ", $adminName)[0]) ?></div>
            </div>
        </header>

        <!-- Mobile Overlay -->
        <div class="mobile-overlay" id="mobileOverlay"></div>

        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <h4><i class="fas fa-graduation-cap"></i> EduTrack</h4>
                <p class="mb-0">Admin Portal</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>

                <li class="has-submenu">
                    <a href="#"><i class="fas fa-users-cog"></i> Manage Users</a>
                    <ul class="submenu">
                        <li><a href="manage_student.php">Manage Students</a></li>
                        <li><a href="manage_teachers.php">Teachers Assignments</a></li>
                        <li><a href="manage_teacheracc.php">Teachers Accounts</a></li>
                        <li><a href="manage_parents.php">Parent Accounts</a></li>
                        <li><a href="create_account.php">Create Accounts</a></li>
                        <li><a href="manage_admins.php">Manage Admins</a></li>
                        <li><a href="Manage_Accounts.php">Password Management</a></li>
                    </ul>
                </li>

                <li class="has-submenu">
                    <a href="#"><i class="fas fa-book-open"></i> Academics</a>
                    <ul class="submenu">
                        <li><a href="year_levels.php">Year Levels</a></li>
                        <li><a href="manage_sections.php">Sections</a></li>
                        <li><a href="admin_subjects_manage.php" class="active">Student Subjects</a></li>
                        <li><a href="subject_adding.php">Add Subjects</a></li>
                        <li><a href="careerpath.php">Career Result</a></li>
                    </ul>
                </li>

                <li class="has-submenu">
                    <a href="#"><i class="fas fa-cogs"></i> System</a>
                    <ul class="submenu">
                        <li><a href="feedbacks.php">View Feedbacks</a></li>
                        <li><a href="archive_manager.php">Archive Manager</a></li>
                        <li><a href="change_pass.php">Settings</a></li>
                    </ul>
                </li>

                <li><a href="logout.php" class="text-danger" onclick="return confirmLogout()"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="content-area" id="contentArea">
                <?php if (isset($_SESSION['warning'])): ?>
                <div class="alert alert-warning alert-notification alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i> 
                    <?= $_SESSION['warning'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['warning']); ?>
                <?php endif; ?>
                
                <!-- Welcome Banner -->
                <div class="welcome-banner">
                    <div class="welcome-content">
                        <div class="welcome-text">
                            <h1>Student Subject Management</h1>
                            <p>Enroll and drop students from subjects as an administrator</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-user-edit"></i>
                        </div>
                    </div>
                </div>

                <!-- Student Selection -->
                <div class="student-selector">
                    <h5><i class="fas fa-user-graduate"></i> Select Student</h5>
                    <form method="POST" class="row g-3">
                        <div class="col-md-8">
                            <select name="student_id" class="form-select" onchange="this.form.submit()">
                                <option value="">-- Select a Student --</option>
                                <?php foreach($students as $student): ?>
                                    <option value="<?= $student['student_id'] ?>" <?= ($selected_student_id == $student['student_id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($student['fullname']) ?> 
                                        (<?= $student['level_name'] ?? 'No Year Level' ?>, <?= $student['section_name'] ?? 'No Section' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </form>
                </div>

                <?php if ($selected_student_id): ?>
                    <?php
                    // Get selected student name for display
                    $selected_student_name = '';
                    foreach($students as $student) {
                        if($student['student_id'] == $selected_student_id) {
                            $selected_student_name = $student['fullname'];
                            break;
                        }
                    }
                    ?>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i> 
                        Managing subjects for: <strong><?= htmlspecialchars($selected_student_name) ?></strong>
                        (<?= $student_info['level_name'] ?? 'No Year Level' ?>, 
                        Section: <?= $student_info['section_name'] ?? 'No Section' ?>)
                        <?php if (!$show_available_subjects && isset($student_info['education_stage'])): ?>
                        <br><small>Note: Subject enrollment is automatic for <?= $student_info['education_stage'] ?> students</small>
                        <?php endif; ?>
                    </div>

                    <!-- Enrolled Subjects Card -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon blue">
                                <i class="fas fa-bookmark"></i>
                            </div>
                            <div>
                                <div class="card-title">Enrolled Subjects</div>
                                <div class="card-subtitle"><?= count($enrolled_subjects) ?> subjects enrolled</div>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (empty($enrolled_subjects)): ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    This student is not enrolled in any subjects yet.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Subject Name</th>
                                                <th>Lecture Units</th>
                                                <th>Lab Units</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($enrolled_subjects as $subject): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($subject['subject_name']) ?></td>
                                                    <td><?= $subject['lecture_units'] ?></td>
                                                    <td><?= $subject['lab_units'] ?></td>
                                                    <td>
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="subject_id" value="<?= $subject['subject_id'] ?>">
                                                            <input type="hidden" name="student_id_hidden" value="<?= $selected_student_id ?>">
                                                            <button type="submit" name="drop_subject" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to drop this student from this subject?')">
                                                                <i class="fas fa-times me-1"></i> Drop
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Available Subjects Card - Only show for Senior High students -->
                    <?php if ($show_available_subjects): ?>
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon green">
                                <i class="fas fa-book-open"></i>
                            </div>
                            <div>
                                <div class="card-title">Available Subjects</div>
                                <div class="card-subtitle"><?= count($available_subjects) ?> subjects available for enrollment</div>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (empty($available_subjects)): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    This student is already enrolled in all available subjects for their year level.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Subject Name</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($available_subjects as $subject): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($subject['subject_name']) ?></td>
                                                    <td>
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="subject_id" value="<?= $subject['subject_id'] ?>">
                                                            <input type="hidden" name="student_id_hidden" value="<?= $selected_student_id ?>">
                                                            <button type="submit" name="enroll_subject" class="btn btn-sm btn-success" onclick="return confirm('Are you sure you want to enroll this student in this subject?')">
                                                                <i class="fas fa-plus me-1"></i> Enroll
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php else: ?>
                    <!-- Information message for non-Senior High students -->
                    <?php if ($selected_student_id && isset($student_info['education_stage']) && $student_info['education_stage'] !== 'Senior High'): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Subject enrollment is automatically managed for <?= htmlspecialchars($student_info['education_stage']) ?> students.
                        Students in Elementary (Grade 1-6) and Junior High (Grade 7-10) are automatically enrolled in all subjects for their year level.
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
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

            // Enhanced logout confirmation
            function confirmLogout() {
                if (confirm('Are you sure you want to logout?')) {
                    localStorage.clear();
                    sessionStorage.clear();
                    return true;
                }
                return false;
            }

            // Set up logout link handler
            const logoutLink = document.querySelector('a[href="logout.php"]');
            if (logoutLink) {
                logoutLink.addEventListener('click', function(e) {
                    if (!confirmLogout()) {
                        e.preventDefault();
                    }
                });
            }

            // Manage browser history for better navigation
            if (window.history && window.history.pushState) {
                window.history.pushState(null, null, window.location.href);
                window.addEventListener('popstate', function() {
                    if (performance.navigation.type === 2) {
                        window.location.reload();
                    }
                });
            }
            
            // Toggle submenu
            document.querySelectorAll(".has-submenu > a").forEach(link => {
                link.addEventListener("click", e => {
                    e.preventDefault();
                    link.parentElement.classList.toggle("open");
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
        });

        // Handle page visibility changes
        window.onpageshow = function(event) {
            if (event.persisted) {
                window.location.reload();
            }
        };
    </script>
</body>
</html>
<?php $conn->close(); ?>