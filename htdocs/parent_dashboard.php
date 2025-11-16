<?php
session_start();
require 'db_connect.php';

if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'parent') {
    header("Location: index.php");
    exit();
}

$parent_account_id = $_SESSION['account_id'];

// Get parent_id from tbl_parents
$stmt = $conn->prepare("SELECT parent_id FROM tbl_parents WHERE account_id = ?");
$stmt->bind_param("i", $parent_account_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    die("No parent record found for this account.");
}

$parent = $result->fetch_assoc();
$parent_id = $parent['parent_id'];

// Get all linked students with their grade level information
$stmt = $conn->prepare("
    SELECT 
        s.student_id, 
        a.first_name, 
        a.last_name,
        yl.year_level_id,
        yl.level_name,
        yl.education_stage,
        sec.section_name
    FROM tbl_parent_student ps
    JOIN tbl_students s ON ps.student_id = s.student_id
    JOIN tbl_accounts a ON s.account_id = a.account_id
    JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
    LEFT JOIN tbl_sections sec ON s.section_id = sec.section_id
    WHERE ps.parent_id = ?
");
$stmt->bind_param("i", $parent_id);
$stmt->execute();
$result = $stmt->get_result();

$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

// --- Feedback Handling ---
$feedback_success = "";
$feedback_error = "";

if (isset($_POST['submit_feedback'])) {
    $feedback = trim($_POST['feedback']);
    if (!empty($feedback)) {
        $stmt = $conn->prepare("INSERT INTO tbl_feedbacks (account_id, feedback_text) VALUES (?, ?)");
        $stmt->bind_param("is", $parent_account_id, $feedback);
        if ($stmt->execute()) {
            $feedback_success = "✅ Feedback submitted successfully!";
        } else {
            $feedback_error = "❌ Failed to submit feedback. Please try again.";
        }
        $stmt->close();
    } else {
        $feedback_error = "Feedback cannot be empty.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Parent Dashboard</title>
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

        /* FIXED: Scrollable Grades Table */
        .grades-table-container {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin: 15px 0;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            background: white;
        }

        .grades-table {
            width: 100%;
            min-width: 800px; /* Ensure table has minimum width for all columns */
            border-collapse: collapse;
            margin: 0;
        }

        .grades-table th {
            background-color: var(--primary);
            color: white;
            font-weight: 600;
            border: none;
            padding: 12px 8px;
            text-align: center;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .grades-table td {
            padding: 10px 8px;
            border: 1px solid #dee2e6;
            text-align: center;
            white-space: nowrap;
        }

        .grades-table thead th:first-child,
        .grades-table tbody td:first-child {
            position: sticky;
            left: 0;
            background: white;
            z-index: 5;
            min-width: 200px;
            text-align: left;
        }

        .grades-table thead th:first-child {
            background: var(--primary);
            z-index: 15;
        }

        .grades-table tfoot td {
            background-color: #f8f9fa;
            font-weight: bold;
            position: sticky;
            bottom: 0;
            z-index: 5;
        }

        .grades-table tfoot td:first-child {
            position: sticky;
            left: 0;
            background: #f8f9fa;
            z-index: 10;
        }

        /* Table cell specific styles */
        .subject-name {
            text-align: left;
            font-weight: 600;
            background: white;
            color: var(--dark);
            min-width: 200px;
        }

        .grade-value {
            text-align: center;
            font-weight: 500;
            min-width: 60px;
        }

        .final-grade {
            text-align: center;
            font-weight: 700;
            color: var(--primary);
            min-width: 80px;
        }

        .semester-col {
            text-align: center;
            min-width: 100px;
        }

        .status-col {
            text-align: center;
            min-width: 100px;
        }

        .student-card {
            border-left: 4px solid var(--accent);
        }

        .student-card .card-header {
            background-color: rgba(26, 188, 156, 0.1);
        }

        .no-grades {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .no-grades i {
            font-size: 4rem;
            margin-bottom: 20px;
            color: var(--secondary);
        }

        .no-grades h5 {
            color: var(--dark);
            margin-bottom: 10px;
        }

        .student-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
        }

        .info-badge {
            background: var(--secondary);
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .subject-not-graded {
            color: #6c757d;
            font-style: italic;
        }

        .grade-missing {
            color: #dc3545;
            font-weight: 500;
        }

        /* Scrollbar styling for better UX */
        .grades-table-container::-webkit-scrollbar {
            height: 8px;
        }

        .grades-table-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        .grades-table-container::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }

        .grades-table-container::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }

        /* Feedback Button */
        .feedback-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--accent);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(26, 188, 156, 0.4);
            z-index: 1000;
            cursor: pointer;
            transition: all 0.3s;
        }

        .feedback-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 16px rgba(26, 188, 156, 0.5);
        }

        .feedback-btn i {
            font-size: 1.5rem;
        }

        /* Modal Styles */
        .modal-content {
            border-radius: 12px;
            border: none;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }

        .modal-header {
            background-color: var(--light);
            border-bottom: 1px solid #eee;
            border-radius: 12px 12px 0 0;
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

            .grades-table {
                min-width: 900px;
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

            .grades-table {
                min-width: 100%;
            }

            .grades-table-container {
                overflow-x: visible;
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
            
            .student-info-badges {
                text-align: center;
                margin-top: 10px;
            }
            
            .info-badge {
                display: block;
                margin: 5px 0;
                width: 100%;
            }
            
            .grades-table {
                font-size: 0.75rem;
                min-width: 700px;
            }

            .grades-table th,
            .grades-table td {
                padding: 8px 4px;
            }

            .subject-name {
                min-width: 150px;
                font-size: 0.8rem;
            }

            .grade-value,
            .semester-col,
            .status-col {
                min-width: 50px;
            }

            .final-grade {
                min-width: 70px;
            }
            
            .feedback-btn {
                bottom: 15px;
                right: 15px;
                width: 50px;
                height: 50px;
            }
        }

        /* Very Small Devices */
        @media (max-width: 360px) {
            .grades-table {
                min-width: 650px;
                font-size: 0.7rem;
            }

            .grades-table th,
            .grades-table td {
                padding: 6px 3px;
            }

            .subject-name {
                min-width: 120px;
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

            .grades-table-container {
                -webkit-overflow-scrolling: touch;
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
                <div class="user-avatar">P</div>
                <div class="user-name">Parent</div>
            </div>
        </header>

        <!-- Mobile Overlay -->
        <div class="mobile-overlay" id="mobileOverlay"></div>

        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <h4><i class="fas fa-graduation-cap"></i> EduTrack</h4>
                <p class="mb-0">Parent Portal</p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="parent_dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Grades</a></li>
                <li><a href="parent_records.php"><i class="fas fa-chart-line"></i> Student Records</a></li>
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
                            <h1>Welcome, Parent!</h1>
                            <p>Track your children's academic progress and performance</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-user-friends"></i>
                        </div>
                    </div>
                </div>

                <!-- Students and Grades Section -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon blue">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <div>
                            <div class="card-title">My Students' Grades</div>
                            <div class="card-subtitle">Monitor your children's academic performance</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($students)): ?>
                            <?php foreach ($students as $student): 
                                $student_id = $student['student_id'];
                                $student_name = htmlspecialchars($student['first_name'] . ' ' . $student['last_name']);
                                $grade_level = htmlspecialchars($student['level_name']);
                                $education_stage = htmlspecialchars($student['education_stage']);
                                $section = htmlspecialchars($student['section_name'] ?? 'Not assigned');

                                // Get all subjects in the student's grade level
                                $subjects_query = "
                                    SELECT subject_id, subject_name, semester 
                                    FROM tbl_subjects 
                                    WHERE year_level_id = ? 
                                    ORDER BY semester, subject_name
                                ";
                                $stmt_subjects = $conn->prepare($subjects_query);
                                $stmt_subjects->bind_param("i", $student['year_level_id']);
                                $stmt_subjects->execute();
                                $subjects_result = $stmt_subjects->get_result();
                                $all_subjects = [];
                                while ($subject = $subjects_result->fetch_assoc()) {
                                    $all_subjects[] = $subject;
                                }

                                // Get student's grades
                                $grades_query = "
                                    SELECT 
                                        s.subject_id,
                                        s.subject_name,
                                        MAX(CASE WHEN g.grading_period = 'Q1' THEN g.grade END) AS q1,
                                        MAX(CASE WHEN g.grading_period = 'Q2' THEN g.grade END) AS q2,
                                        MAX(CASE WHEN g.grading_period = 'Q3' THEN g.grade END) AS q3,
                                        MAX(CASE WHEN g.grading_period = 'Q4' THEN g.grade END) AS q4,
                                        MAX(CASE WHEN g.grading_period = 'Midterm' THEN g.grade END) AS midterm,
                                        MAX(CASE WHEN g.grading_period = 'Final' THEN g.grade END) AS final,
                                        MAX(g.remarks) AS remarks
                                    FROM tbl_grades g
                                    LEFT JOIN tbl_subjects s ON g.subject_id = s.subject_id
                                    WHERE g.student_id = ?
                                    GROUP BY s.subject_id, s.subject_name
                                ";
                                
                                $stmt_grades = $conn->prepare($grades_query);
                                $stmt_grades->bind_param("i", $student_id);
                                $stmt_grades->execute();
                                $grades_result = $stmt_grades->get_result();
                                $student_grades = [];
                                while ($grade = $grades_result->fetch_assoc()) {
                                    $student_grades[$grade['subject_id']] = $grade;
                                }
                            ?>
                                <div class="card student-card mb-4">
                                    <div class="card-header">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <h5 class="mb-0">
                                                <i class="fas fa-user me-2"></i>
                                                <?php echo $student_name; ?>
                                            </h5>
                                            <div class="student-info-badges">
                                                <span class="info-badge me-2">
                                                    <i class="fas fa-graduation-cap me-1"></i>
                                                    <?php echo $grade_level; ?>
                                                </span>
                                                <span class="info-badge me-2">
                                                    <i class="fas fa-layer-group me-1"></i>
                                                    <?php echo $education_stage; ?>
                                                </span>
                                                <span class="info-badge">
                                                    <i class="fas fa-users me-1"></i>
                                                    <?php echo $section; ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <!-- Student Information -->
                                        <div class="student-info">
                                            <div class="row">
                                                <div class="col-md-4">
                                                    <strong>Grade Level:</strong> <?php echo $grade_level; ?>
                                                </div>
                                                <div class="col-md-4">
                                                    <strong>Education Stage:</strong> <?php echo $education_stage; ?>
                                                </div>
                                                <div class="col-md-4">
                                                    <strong>Section:</strong> <?php echo $section; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if (!empty($all_subjects)): ?>
                                            <!-- FIXED: Scrollable Grades Table Container -->
                                            <div class="grades-table-container">
                                                <table class="grades-table">
                                                    <thead>
                                                        <tr>
                                                            <th class="subject-name">Subject</th>
                                                            <th class="semester-col">Semester</th>
                                                            <th class="grade-value">Q1</th>
                                                            <th class="grade-value">Q2</th>
                                                            <th class="grade-value">Q3</th>
                                                            <th class="grade-value">Q4</th>
                                                            <th class="final-grade">Final Grade</th>
                                                            <th class="status-col">Status</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php 
                                                        $total_final_grade = 0;
                                                        $graded_subjects_count = 0;
                                                        foreach ($all_subjects as $subject): 
                                                            $subject_id = $subject['subject_id'];
                                                            $subject_name = htmlspecialchars($subject['subject_name']);
                                                            $semester = htmlspecialchars($subject['semester'] ?? 'N/A');
                                                            
                                                            $grade_data = $student_grades[$subject_id] ?? null;
                                                            
                                                            $q1 = $grade_data['q1'] ?? null;
                                                            $q2 = $grade_data['q2'] ?? null;
                                                            $q3 = $grade_data['q3'] ?? null;
                                                            $q4 = $grade_data['q4'] ?? null;
                                                            $final_grade = $grade_data['final'] ?? null;
                                                            
                                                            $has_grades = $q1 !== null || $q2 !== null || $q3 !== null || $q4 !== null || $final_grade !== null;
                                                            
                                                            if ($final_grade !== null) {
                                                                $total_final_grade += $final_grade;
                                                                $graded_subjects_count++;
                                                            }
                                                        ?>
                                                            <tr class="<?php echo !$has_grades ? 'subject-not-graded' : ''; ?>">
                                                                <td class="subject-name">
                                                                    <?php echo $subject_name; ?>
                                                                    <?php if (!$has_grades): ?>
                                                                        <small class="text-muted d-block">(Not yet graded)</small>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="semester-col"><?php echo $semester; ?></td>
                                                                <td class="grade-value">
                                                                    <?php if ($q1 !== null): ?>
                                                                        <?php echo $q1; ?>
                                                                    <?php else: ?>
                                                                        <span class="grade-missing">-</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="grade-value">
                                                                    <?php if ($q2 !== null): ?>
                                                                        <?php echo $q2; ?>
                                                                    <?php else: ?>
                                                                        <span class="grade-missing">-</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="grade-value">
                                                                    <?php if ($q3 !== null): ?>
                                                                        <?php echo $q3; ?>
                                                                    <?php else: ?>
                                                                        <span class="grade-missing">-</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="grade-value">
                                                                    <?php if ($q4 !== null): ?>
                                                                        <?php echo $q4; ?>
                                                                    <?php else: ?>
                                                                        <span class="grade-missing">-</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="final-grade">
                                                                    <?php if ($final_grade !== null): ?>
                                                                        <?php echo $final_grade; ?>
                                                                    <?php else: ?>
                                                                        <span class="grade-missing">-</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                                <td class="status-col">
                                                                    <?php if ($has_grades): ?>
                                                                        <span class="badge bg-success">Graded</span>
                                                                    <?php else: ?>
                                                                        <span class="badge bg-warning">Pending</span>
                                                                    <?php endif; ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                    <!-- General Average Row -->
                                                    <?php if ($graded_subjects_count > 0): ?>
                                                        <tfoot>
                                                            <tr style="background-color: #f8f9fa;">
                                                                <td colspan="6" class="text-end"><strong>General Average:</strong></td>
                                                                <td class="final-grade">
                                                                    <strong><?php echo number_format($total_final_grade / $graded_subjects_count, 2); ?></strong>
                                                                </td>
                                                                <td class="status-col">
                                                                    <?php 
                                                                    $general_average = $total_final_grade / $graded_subjects_count;
                                                                    $status_class = $general_average >= 75 ? 'bg-success' : 'bg-danger';
                                                                    $status_text = $general_average >= 75 ? 'PASSED' : 'FAILED';
                                                                    ?>
                                                                    <span class="badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                                                                </td>
                                                            </tr>
                                                        </tfoot>
                                                    <?php endif; ?>
                                                </table>
                                            </div>
                                            
                                            <!-- Summary Information -->
                                            <div class="row mt-3">
                                                <div class="col-md-6">
                                                    <div class="alert alert-info">
                                                        <h6><i class="fas fa-info-circle me-2"></i>Summary</h6>
                                                        <div class="small">
                                                            <strong>Total Subjects:</strong> <?php echo count($all_subjects); ?><br>
                                                            <strong>Graded Subjects:</strong> <?php echo $graded_subjects_count; ?><br>
                                                            <strong>Pending Grades:</strong> <?php echo count($all_subjects) - $graded_subjects_count; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="alert alert-light">
                                                        <h6><i class="fas fa-clipboard-check me-2"></i>Legend</h6>
                                                        <div class="small">
                                                            <span class="badge bg-success me-2">Graded</span> Grades have been recorded<br>
                                                            <span class="badge bg-warning me-2">Pending</span> Waiting for teacher input<br>
                                                            <span class="text-muted italic">Italic subjects</span> No grades recorded yet
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="no-grades">
                                                <i class="fas fa-books"></i>
                                                <h5>No subjects found for <?php echo $grade_level; ?></h5>
                                                <p>Please contact the school administration if this seems incorrect</p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-grades">
                                <i class="fas fa-users"></i>
                                <h5>No students linked to your account</h5>
                                <p>Please contact the school administration to link your children to your parent account</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Feedback Button -->
    <div class="feedback-btn" data-bs-toggle="modal" data-bs-target="#feedbackModal">
        <i class="fas fa-comment-dots"></i>
    </div>

    <!-- Success/Error Notification -->
    <?php if (!empty($feedback_success)): ?>
        <div class="alert alert-success alert-notification alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= htmlspecialchars($feedback_success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if (!empty($feedback_error)): ?>
        <div class="alert alert-danger alert-notification alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?= htmlspecialchars($feedback_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Feedback Modal -->
    <div class="modal fade" id="feedbackModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-comment-dots me-2"></i> Send Feedback</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="post">
                    <div class="modal-body">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Warning:</strong> Your feedback is not anonymous. Administrators will see your name along with your feedback.
                        </div>
                        <div class="mb-3">
                            <label for="feedbackText" class="form-label">Your Feedback</label>
                            <textarea class="form-control" id="feedbackText" name="feedback" rows="5" placeholder="Share your thoughts, suggestions, or concerns..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="submit_feedback" class="btn btn-success">
                            <i class="fas fa-paper-plane me-1"></i> Submit Feedback
                        </button>
                    </div>
                </form>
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

            // Add scroll indicators for tables on mobile
            const tableContainers = document.querySelectorAll('.grades-table-container');
            tableContainers.forEach(container => {
                if (container.scrollWidth > container.clientWidth) {
                    container.style.border = '2px solid #e9ecef';
                    container.style.position = 'relative';
                    
                    // Add scroll hint
                    const hint = document.createElement('div');
                    hint.className = 'scroll-hint';
                    hint.innerHTML = '<small class="text-muted"><i class="fas fa-arrows-left-right me-1"></i>Scroll to see all grades</small>';
                    hint.style.cssText = 'position: absolute; top: 5px; right: 10px; z-index: 20;';
                    
                    container.style.paddingTop = '25px';
                    container.appendChild(hint);
                }
            });
        });

        function confirmLogout() {
            return confirm('Are you sure you want to logout?');
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert-notification');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Clear form when modal is hidden
        document.getElementById('feedbackModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('feedbackText').value = '';
        });
        
        // Show modal if there was an error
        <?php if (!empty($feedback_error)): ?>
            document.addEventListener('DOMContentLoaded', function() {
                var feedbackModal = new bootstrap.Modal(document.getElementById('feedbackModal'));
                feedbackModal.show();
            });
        <?php endif; ?>
    </script>
</body>
</html>
<?php $conn->close(); ?>