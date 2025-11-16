<?php
session_start();
require 'db_connect.php';

// Ensure only logged-in students can access
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

$account_id = $_SESSION['account_id'];
$selected_grade_level = isset($_GET['grade_level']) ? intval($_GET['grade_level']) : null;
$selected_semester = isset($_GET['semester']) ? $_GET['semester'] : 'all';

// Fetch student information with more details
$sql = "SELECT s.student_id, s.lrn, s.year_level_id, yl.level_name, yl.education_stage,
               a.first_name, a.last_name, a.email, a.contact_number,
               sec.section_name
        FROM tbl_students s 
        JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id 
        JOIN tbl_accounts a ON s.account_id = a.account_id
        LEFT JOIN tbl_sections sec ON s.section_id = sec.section_id
        WHERE s.account_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $account_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

if (!$student) {
    die("Student record not found.");
}

$student_id = $student['student_id'];
$current_grade_level = $student['year_level_id'];
$current_level_name = $student['level_name'];
$education_stage = $student['education_stage'];
$student_name = $student['first_name'] . ' ' . $student['last_name'];

// Fetch available grade levels for this student
$grade_levels_sql = "SELECT DISTINCT yl.year_level_id, yl.level_name, yl.education_stage
                     FROM tbl_grades g
                     JOIN tbl_subjects s ON g.subject_id = s.subject_id
                     JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
                     WHERE g.student_id = ?
                     ORDER BY yl.year_level_id";
$stmt = $conn->prepare($grade_levels_sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$grade_levels_result = $stmt->get_result();
$available_grade_levels = [];

while ($row = $grade_levels_result->fetch_assoc()) {
    $available_grade_levels[] = $row;
}

// If no specific grade level is selected, default to current grade level
if (!$selected_grade_level && !empty($available_grade_levels)) {
    $selected_grade_level = $current_grade_level;
} elseif (!$selected_grade_level) {
    $selected_grade_level = 0;
}

// Fetch grades for the selected grade level
$grades_data = [];
$semesters_available = [];

if ($selected_grade_level > 0) {
    $grades_sql = "
        SELECT 
            s.subject_id,
            s.subject_name,
            s.semester,
            MAX(CASE WHEN g.grading_period = 'Q1' THEN g.grade END) AS q1,
            MAX(CASE WHEN g.grading_period = 'Q2' THEN g.grade END) AS q2,
            MAX(CASE WHEN g.grading_period = 'Q3' THEN g.grade END) AS q3,
            MAX(CASE WHEN g.grading_period = 'Q4' THEN g.grade END) AS q4,
            MAX(CASE WHEN g.grading_period = 'Midterm' THEN g.grade END) AS midterm,
            MAX(CASE WHEN g.grading_period = 'Final' THEN g.grade END) AS final,
            MAX(g.remarks) AS remarks,
            MAX(CONCAT(COALESCE(a.first_name,''),' ',COALESCE(a.last_name,''))) AS teacher_name,
            MAX(g.date_recorded) AS date_recorded
        FROM tbl_grades g
        JOIN tbl_subjects s ON g.subject_id = s.subject_id
        LEFT JOIN tbl_accounts a ON g.teacher_account_id = a.account_id
        WHERE g.student_id = ? AND s.year_level_id = ?
        GROUP BY s.subject_id, s.subject_name, s.semester
        ORDER BY s.semester, s.subject_name ASC
    ";
    
    $stmt = $conn->prepare($grades_sql);
    $stmt->bind_param("ii", $student_id, $selected_grade_level);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $grades_data[] = $row;
        if ($row['semester'] && !in_array($row['semester'], $semesters_available)) {
            $semesters_available[] = $row['semester'];
        }
    }
}

// Get the name of the selected grade level
$selected_level_name = "No Grades Available";
if ($selected_grade_level > 0) {
    $level_name_sql = "SELECT level_name FROM tbl_yearlevels WHERE year_level_id = ?";
    $stmt = $conn->prepare($level_name_sql);
    $stmt->bind_param("i", $selected_grade_level);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $selected_level_name = $row['level_name'];
    }
}

// Fetch detailed grade computation for a specific subject (if requested)
$subject_details = null;
if (isset($_GET['subject_id']) && $selected_grade_level > 0) {
    $subject_id = intval($_GET['subject_id']);
    
    // Get subject name
    $subject_sql = "SELECT subject_name FROM tbl_subjects WHERE subject_id = ?";
    $stmt = $conn->prepare($subject_sql);
    $stmt->bind_param("i", $subject_id);
    $stmt->execute();
    $subject_result = $stmt->get_result();
    $subject_name = $subject_result->fetch_assoc()['subject_name'];
    
    // Get detailed scores from teacher's scoring system
    $detailed_scores_sql = "
        SELECT quiz1, quiz2, midterm, activity1, activity2, project, assignments, final, 
               created_at, updated_at
        FROM tbl_scores 
        WHERE student_id = ? AND subject_id = ?
    ";
    $stmt = $conn->prepare($detailed_scores_sql);
    $stmt->bind_param("ii", $student_id, $subject_id);
    $stmt->execute();
    $detailed_result = $stmt->get_result();
    $subject_details = $detailed_result->fetch_assoc();
    
    if ($subject_details) {
        $subject_details['subject_name'] = $subject_name;
        
        // Calculate component averages
        $quizzes = array_filter([$subject_details['quiz1'], $subject_details['quiz2']], function($v) {
            return $v !== null && $v > 0;
        });
        $subject_details['quiz_avg'] = !empty($quizzes) ? array_sum($quizzes) / count($quizzes) : null;
        
        $activities = array_filter([$subject_details['activity1'], $subject_details['activity2']], function($v) {
            return $v !== null && $v > 0;
        });
        $subject_details['activity_avg'] = !empty($activities) ? array_sum($activities) / count($activities) : null;
        
        // Calculate overall average
        $all_scores = array_filter([
            $subject_details['quiz1'], $subject_details['quiz2'], 
            $subject_details['midterm'], $subject_details['activity1'], 
            $subject_details['activity2'], $subject_details['project'], 
            $subject_details['assignments'], $subject_details['final']
        ], function($v) {
            return $v !== null && $v > 0;
        });
        
        $subject_details['overall_avg'] = !empty($all_scores) ? array_sum($all_scores) / count($all_scores) : null;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Student Records</title>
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

        /* Card Styles */
        .card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            transition: transform 0.3s, box-shadow 0.3s;
            overflow: hidden;
            margin-bottom: 20px;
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
            background: white;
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

        /* Filter Styles */
        .level-selector {
            background: #e3f2fd;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .semester-filter {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .level-btn {
            margin: 3px;
            padding: 8px 15px;
            border: 1px solid var(--secondary);
            background: white;
            border-radius: 5px;
            font-size: 14px;
            text-decoration: none;
            color: var(--secondary);
            transition: all 0.3s;
            font-weight: 500;
            display: inline-block;
        }

        .level-btn:hover, .level-btn.active {
            background: var(--secondary);
            color: white;
            transform: translateY(-1px);
        }

        .semester-btn {
            margin: 2px;
            padding: 6px 12px;
            border: 1px solid #6c757d;
            background: white;
            border-radius: 4px;
            font-size: 12px;
            text-decoration: none;
            color: #6c757d;
            transition: all 0.3s;
            display: inline-block;
        }

        .semester-btn:hover, .semester-btn.active {
            background: var(--secondary);
            color: white;
            border-color: var(--secondary);
        }

        /* Table Styles */
        .grades-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
            font-size: 14px;
        }

        .grades-table th {
            background: var(--primary);
            color: white;
            padding: 12px 8px;
            text-align: center;
            border: 1px solid #ddd;
            font-weight: 600;
        }

        .grades-table td {
            padding: 10px 8px;
            border: 1px solid #ddd;
            text-align: center;
        }

        .subject-name {
            text-align: left;
            font-weight: 600;
            background: var(--light);
            color: var(--dark);
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .subject-name:hover {
            background-color: #d6eaf8;
            text-decoration: underline;
        }

        .quarter-header {
            background: var(--secondary);
            color: white;
        }

        .final-grade {
            background: #e3f2fd;
            font-weight: bold;
            color: var(--dark);
        }

        .remarks-col {
            background: #f5f5f5;
        }

        .passed { 
            color: var(--accent); 
            font-weight: bold; 
        }
        .failed { 
            color: #e74c3c; 
            font-weight: bold; 
        }

        .semester-section {
            margin: 15px 0;
            padding: 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            background: white;
        }

        .semester-title {
            background: var(--accent);
            color: white;
            padding: 10px;
            font-weight: 600;
            text-align: center;
            margin-bottom: 15px;
            border-radius: 5px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            color: var(--secondary);
        }

        .empty-state h5 {
            color: var(--dark);
            margin-bottom: 10px;
        }

        /* Print Button */
        .print-btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .print-btn:hover {
            background: #2980b9;
            transform: translateY(-2px);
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
            
            .grades-table {
                font-size: 12px;
            }
            
            .grades-table th, 
            .grades-table td {
                padding: 8px 4px;
            }
            
            .level-btn, .semester-btn {
                display: block;
                width: 100%;
                margin: 5px 0;
                text-align: center;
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
            
            button, .btn, .tab {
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

        /* Modal Styles */
        .modal-content {
            border-radius: 10px;
            border: none;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }

        .modal-header {
            background: var(--primary);
            color: white;
            border-bottom: none;
            border-radius: 10px 10px 0 0;
        }

        .grade-detail-item {
            padding: 10px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
        }

        .grade-detail-item:last-child {
            border-bottom: none;
        }

        .grade-component {
            font-weight: 500;
        }

        .grade-value {
            font-weight: 600;
            color: var(--secondary);
        }

        .grade-average {
            background: #e3f2fd;
            border-radius: 5px;
            padding: 8px;
            margin-top: 5px;
            font-weight: 600;
        }

        @media print {
            .level-selector, .semester-filter, .print-btn, .sidebar, .app-header, .mobile-overlay { 
                display: none; 
            }
            body { background: white; }
            .content-area { 
                padding: 0;
                margin-left: 0 !important;
                width: 100% !important;
            }
            .card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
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
                <div class="user-avatar"><?= substr($student_name, 0, 1) ?></div>
                <div class="user-name"><?= htmlspecialchars(explode(" ", $student_name)[0]) ?></div>
            </div>
        </header>

        <!-- Mobile Overlay -->
        <div class="mobile-overlay" id="mobileOverlay"></div>

        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <h4><i class="fas fa-graduation-cap"></i> EduTrack</h4>
                <p class="mb-0">Student Portal</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="student_dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="grades_view.php"><i class="fas fa-chart-bar"></i> Grades</a></li>
                <li><a href="student_activities.php"><i class="fas fa-tasks"></i> Activities</a></li>
                <li><a href="student_records.php"><i class="fas fa-chart-line"></i> Records</a></li>
                <li><a href="careerpath.php"><i class="fas fa-clipboard-check"></i> Career Test</a></li>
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
                            <h1>Welcome, <?= htmlspecialchars(explode(" ", $student_name)[0]) ?>!</h1>
                            <p>View your academic records and grade history</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div class="card-icon blue">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <div>
                            <div class="card-title">Academic Records</div>
                            <div class="card-subtitle">View your grades and academic performance</div>
                        </div>
                        <button class="print-btn ms-auto" onclick="window.print()">
                            <i class="fas fa-print"></i> Print Records
                        </button>
                    </div>
                    <div class="card-body">
                        <!-- Grade Level Selector -->
                        <div class="level-selector">
                            <strong><i class="fas fa-filter me-2"></i>Select Grade Level:</strong>
                            <?php if (!empty($available_grade_levels)): ?>
                                <?php foreach ($available_grade_levels as $level): ?>
                                    <a href="student_records.php?grade_level=<?= $level['year_level_id'] ?>" 
                                       class="level-btn <?= $selected_grade_level == $level['year_level_id'] ? 'active' : '' ?>">
                                        <?= htmlspecialchars($level['level_name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="text-muted">No grade records available yet.</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($selected_grade_level > 0): ?>
                        <!-- Semester Filter -->
                        <div class="semester-filter">
                            <strong><i class="fas fa-calendar me-2"></i>Filter by Semester:</strong>
                            <a href="student_records.php?grade_level=<?= $selected_grade_level ?>&semester=all" 
                               class="semester-btn <?= $selected_semester == 'all' ? 'active' : '' ?>">
                                All Semesters
                            </a>
                            <?php foreach ($semesters_available as $semester): ?>
                                <a href="student_records.php?grade_level=<?= $selected_grade_level ?>&semester=<?= urlencode($semester) ?>" 
                                   class="semester-btn <?= $selected_semester == $semester ? 'active' : '' ?>">
                                    <?= htmlspecialchars($semester) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <!-- Student Information Card -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0"><i class="fas fa-user-graduate me-2"></i>Student Information</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <p><strong>Name:</strong> <?= htmlspecialchars(strtoupper($student['last_name'] . ', ' . $student['first_name'])) ?></p>
                                        <p><strong>LRN:</strong> <?= htmlspecialchars($student['lrn'] ?? 'N/A') ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>Grade Level:</strong> <?= htmlspecialchars($selected_level_name) ?></p>
                                        <p><strong>Section:</strong> <?= htmlspecialchars($student['section_name'] ?? 'N/A') ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Grades Display -->
                        <?php if (!empty($grades_data)): ?>
                            <?php
                            // Group by semester and filter by selected semester
                            $grouped_by_semester = [];
                            foreach ($grades_data as $grade) {
                                $semester = $grade['semester'] ?: 'Full Year';
                                
                                // Apply semester filter
                                if ($selected_semester !== 'all' && $semester !== $selected_semester) {
                                    continue;
                                }
                                
                                $grouped_by_semester[$semester][] = $grade;
                            }
                            ?>
                            
                            <?php if (empty($grouped_by_semester)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-search"></i>
                                    <h5>No grades found for the selected semester</h5>
                                    <p>Try selecting a different semester or view all semesters.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($grouped_by_semester as $semester => $semester_grades): ?>
                                    <div class="semester-section">
                                        <?php if (count($grouped_by_semester) > 1): ?>
                                            <div class="semester-title">
                                                <i class="fas fa-calendar-alt me-2"></i>
                                                <?= htmlspecialchars($semester) ?> GRADING
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="table-responsive">
                                            <table class="grades-table">
                                                <thead>
                                                    <tr>
                                                        <th rowspan="2">LEARNING AREAS</th>
                                                        <th colspan="4" class="quarter-header">QUARTERLY GRADES</th>
                                                        <th rowspan="2">FINAL GRADE</th>
                                                        <th rowspan="2">REMARKS</th>
                                                    </tr>
                                                    <tr>
                                                        <th class="quarter-header">1</th>
                                                        <th class="quarter-header">2</th>
                                                        <th class="quarter-header">3</th>
                                                        <th class="quarter-header">4</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php 
                                                    $total_final_grade = 0;
                                                    $subjects_count = 0;
                                                    ?>
                                                    
                                                    <?php foreach ($semester_grades as $grade): ?>
                                                        <?php
                                                        // Calculate final grade
                                                        $grades_array = array_filter([
                                                            $grade['q1'], $grade['q2'], $grade['q3'], $grade['q4']
                                                        ], function($v) { 
                                                            return $v !== null && $v !== '' && is_numeric($v); 
                                                        });
                                                        
                                                        $quarter_avg = !empty($grades_array) ? array_sum($grades_array) / count($grades_array) : null;
                                                        $final_grade = $grade['final'] ?? $quarter_avg;
                                                        $final_grade = $final_grade !== null ? round($final_grade, 2) : '';
                                                        
                                                        $remarks = '';
                                                        if ($final_grade !== '') {
                                                            $remarks = ($final_grade >= 75) ? 'PASSED' : 'FAILED';
                                                            $total_final_grade += $final_grade;
                                                            $subjects_count++;
                                                        }
                                                        ?>
                                                        <tr>
                                                            <td class="subject-name" 
                                                                onclick="showGradeDetails(<?= $grade['subject_id'] ?>, '<?= htmlspecialchars($grade['subject_name']) ?>')"
                                                                title="Click to view grade computation details">
                                                                <i class="fas fa-info-circle me-1"></i>
                                                                <?= htmlspecialchars($grade['subject_name']) ?>
                                                            </td>
                                                            <td><?= htmlspecialchars($grade['q1'] ?? '') ?></td>
                                                            <td><?= htmlspecialchars($grade['q2'] ?? '') ?></td>
                                                            <td><?= htmlspecialchars($grade['q3'] ?? '') ?></td>
                                                            <td><?= htmlspecialchars($grade['q4'] ?? '') ?></td>
                                                            <td class="final-grade"><?= $final_grade ?></td>
                                                            <td class="remarks-col <?= $remarks === 'PASSED' ? 'passed' : 'failed' ?>">
                                                                <?= $remarks ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                    
                                                    <!-- Summary Row -->
                                                    <tr style="background: #e0e0e0;">
                                                        <td class="subject-name"><strong>GENERAL AVERAGE</strong></td>
                                                        <td colspan="4"></td>
                                                        <td class="final-grade">
                                                            <strong>
                                                                <?= $subjects_count > 0 ? round($total_final_grade / $subjects_count, 2) : '' ?>
                                                            </strong>
                                                        </td>
                                                        <td class="remarks-col">
                                                            <strong>
                                                                <?= $subjects_count > 0 ? 
                                                                    (($total_final_grade / $subjects_count) >= 75 ? 'PASSED' : 'FAILED') : '' ?>
                                                            </strong>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-file-alt"></i>
                                <h5>No grade records found for <?= htmlspecialchars($selected_level_name) ?></h5>
                                <p>Grades will appear here once they are recorded by your teachers.</p>
                            </div>
                        <?php endif; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-graduation-cap"></i>
                                <h5>Select a Grade Level</h5>
                                <p>Choose a grade level from the options above to view your academic records.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Grade Details Modal -->
    <div class="modal fade" id="gradeDetailsModal" tabindex="-1" aria-labelledby="gradeDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="gradeDetailsModalLabel">Grade Computation Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="gradeDetailsContent">
                    <!-- Content will be loaded via JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile menu functionality
        document.addEventListener('DOMContentLoaded', function() {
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
        });

        function showGradeDetails(subjectId, subjectName) {
            // Show loading state
            document.getElementById('gradeDetailsContent').innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading grade details...</p>
                </div>
            `;
            
            // Set modal title
            document.getElementById('gradeDetailsModalLabel').textContent = 'Grade Details: ' + subjectName;
            
            // Show modal
            var modal = new bootstrap.Modal(document.getElementById('gradeDetailsModal'));
            modal.show();
            
            // Fetch grade details via AJAX
            fetch('student_records.php?grade_level=<?= $selected_grade_level ?>&subject_id=' + subjectId)
                .then(response => response.text())
                .then(html => {
                    // This would normally return JSON, but we're handling it in the same file
                    // For now, we'll create the content based on the PHP variable
                    <?php if ($subject_details): ?>
                    document.getElementById('gradeDetailsContent').innerHTML = `
                        <h6 class="mb-3">${subjectName} - Grade Breakdown</h6>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Quiz 1:</span>
                            <span class="grade-value"><?= $subject_details['quiz1'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Quiz 2:</span>
                            <span class="grade-value"><?= $subject_details['quiz2'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Quizzes Average:</span>
                            <span class="grade-value"><?= $subject_details['quiz_avg'] ? round($subject_details['quiz_avg'], 2) : 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Activity 1:</span>
                            <span class="grade-value"><?= $subject_details['activity1'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Activity 2:</span>
                            <span class="grade-value"><?= $subject_details['activity2'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Activities Average:</span>
                            <span class="grade-value"><?= $subject_details['activity_avg'] ? round($subject_details['activity_avg'], 2) : 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Midterm Exam:</span>
                            <span class="grade-value"><?= $subject_details['midterm'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Project:</span>
                            <span class="grade-value"><?= $subject_details['project'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Assignments:</span>
                            <span class="grade-value"><?= $subject_details['assignments'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-detail-item">
                            <span class="grade-component">Final Exam:</span>
                            <span class="grade-value"><?= $subject_details['final'] ?? 'N/A' ?></span>
                        </div>
                        
                        <div class="grade-average mt-3 p-3">
                            <div class="d-flex justify-content-between">
                                <span>Overall Average:</span>
                                <strong><?= $subject_details['overall_avg'] ? round($subject_details['overall_avg'], 2) : 'N/A' ?></strong>
                            </div>
                        </div>
                        
                        <?php if ($subject_details['updated_at']): ?>
                        <div class="text-muted small mt-3">
                            Last updated: <?= date('M j, Y g:i A', strtotime($subject_details['updated_at'])) ?>
                        </div>
                        <?php endif; ?>
                    `;
                    <?php else: ?>
                    document.getElementById('gradeDetailsContent').innerHTML = `
                        <div class="text-center py-4">
                            <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                            <h6>Detailed grade breakdown not available</h6>
                            <p class="text-muted">The detailed computation for this subject is not currently available.</p>
                        </div>
                    `;
                    <?php endif; ?>
                })
                .catch(error => {
                    document.getElementById('gradeDetailsContent').innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i> 
                            Error loading grade details. Please try again.
                        </div>
                    `;
                    console.error('Error:', error);
                });
        }
        
        // Auto-close alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>
<?php $conn->close(); ?>