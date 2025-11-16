<?php
session_start();
require 'db_connect.php';

if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'teacher') {
    header("Location: index.php");
    exit();
}

$teacher_id = $_SESSION['account_id'];
$teacher_name = $_SESSION['fullname'] ?? 'Teacher';

/* =========================
   PHILIPPINE GRADING SYSTEM HELPERS
========================= */
function get_ph_remarks($grade) {
    if ($grade >= 90 && $grade <= 100) return 'Outstanding';
    if ($grade >= 85 && $grade <= 89) return 'Very Satisfactory';
    if ($grade >= 80 && $grade <= 84) return 'Satisfactory';
    if ($grade >= 75 && $grade <= 79) return 'Fairly Satisfactory';
    return 'Did Not Meet Expectations';
}

function get_ph_remarks_class($remarks) {
    switch ($remarks) {
        case 'Outstanding': return 'bg-success';
        case 'Very Satisfactory': return 'bg-primary';
        case 'Satisfactory': return 'bg-info';
        case 'Fairly Satisfactory': return 'bg-warning';
        default: return 'bg-danger';
    }
}

function normalize_ph_grade($grade) {
    $grade = floatval($grade);
    if ($grade < 0) return 0;
    if ($grade > 100) return 100;
    return round($grade, 2);
}

/* =========================
   FETCH ASSIGNED CLASSES
========================= */
$assigned_classes = [];
$stmt = $conn->prepare("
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
");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res) {
    while ($row = $res->fetch_assoc()) $assigned_classes[] = $row;
}
$stmt->close();

/* =========================
   SUBMIT QUARTERLY GRADES
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['submit_quarter_grades'])) {
        $student_id = intval($_POST['student_id']);
        $subject_id = intval($_POST['subject_id']);
        
        // Process each quarter grade
        $quarters = ['q1', 'q2', 'q3', 'q4'];
        $success_count = 0;
        
        foreach ($quarters as $quarter) {
            if (!empty($_POST[$quarter]) && is_numeric($_POST[$quarter])) {
                $grade_value = normalize_ph_grade($_POST[$quarter]);
                $grading_period = strtoupper($quarter);
                
                // Check if subject exists and teacher is assigned
                $check = $conn->prepare("
                    SELECT ta.assignment_id 
                    FROM tbl_teacher_assignments ta 
                    WHERE ta.teacher_account_id = ? AND ta.subject_id = ?
                ");
                $check->bind_param("ii", $teacher_id, $subject_id);
                $check->execute();
                $check->store_result();
                
                if ($check->num_rows > 0) {
                    // Insert or update quarter grade using ON DUPLICATE KEY
                    $stmt = $conn->prepare("
                        INSERT INTO tbl_grades (student_id, subject_id, teacher_account_id, grading_period, grade)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE 
                            grade = VALUES(grade),
                            teacher_account_id = VALUES(teacher_account_id),
                            date_recorded = CURRENT_TIMESTAMP
                    ");
                    $stmt->bind_param("iiisd", $student_id, $subject_id, $teacher_id, $grading_period, $grade_value);
                    
                    if ($stmt->execute()) {
                        $success_count++;
                    }
                    $stmt->close();
                }
                $check->close();
            }
            else if (isset($_POST[$quarter]) && $_POST[$quarter] === '') {
        // If explicitly empty, delete the grade
        $stmt = $conn->prepare("
            DELETE FROM tbl_grades 
            WHERE student_id = ? AND subject_id = ? AND grading_period = ?
        ");
        @$stmt->bind_param("iis", $student_id, $subject_id, strtoupper($quarter));
        $stmt->execute();
        $stmt->close();
        }
        }

        // Update final grade if any quarters were updated
        if ($success_count > 0) {
            update_final_grade($conn, $student_id, $subject_id, $teacher_id);
            $success_msg = "Grades updated successfully!";
        } else {
            $error_msg = "No grades were updated.";
        }
    }
    
    // Handle final grade submission (manual override)
    if (isset($_POST['submit_final_grade'])) {
        $student_id = intval($_POST['student_id']);
        $subject_id = intval($_POST['subject_id']);
        $final_grade = normalize_ph_grade($_POST['final_grade']);
        $remarks = get_ph_remarks($final_grade);
        
        // Verify teacher is assigned to this subject
        $check = $conn->prepare("
            SELECT ta.assignment_id 
            FROM tbl_teacher_assignments ta 
            WHERE ta.teacher_account_id = ? AND ta.subject_id = ?
        ");
        $check->bind_param("ii", $teacher_id, $subject_id);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows > 0) {
            $stmt = $conn->prepare("
                INSERT INTO tbl_grades (student_id, subject_id, teacher_account_id, grading_period, grade, remarks)
                VALUES (?, ?, ?, 'Final', ?, ?)
                ON DUPLICATE KEY UPDATE 
                    grade = VALUES(grade),
                    remarks = VALUES(remarks),
                    teacher_account_id = VALUES(teacher_account_id)
            ");
            $stmt->bind_param("iidsd", $student_id, $subject_id, $teacher_id, $final_grade, $remarks);
            
            if ($stmt->execute()) {
                $success_msg = "Final grade updated successfully!";
            } else {
                $error_msg = "Error updating final grade: " . $conn->error;
            }
            $stmt->close();
        } else {
            $error_msg = "You are not assigned to this subject.";
        }
        $check->close();
    }
}

// Function to update final grade based on quarter grades
function update_final_grade($conn, $student_id, $subject_id, $teacher_id) {
    // Get all quarter grades
    $stmt = $conn->prepare("
        SELECT grading_period, grade 
        FROM tbl_grades 
        WHERE student_id = ? AND subject_id = ? AND grading_period IN ('Q1', 'Q2', 'Q3', 'Q4')
    ");
    $stmt->bind_param("ii", $student_id, $subject_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $quarters = ['Q1' => null, 'Q2' => null, 'Q3' => null, 'Q4' => null];
    while ($row = $result->fetch_assoc()) {
        $quarters[$row['grading_period']] = $row['grade'];
    }
    $stmt->close();
    
    // Calculate final grade if all quarters have grades
    if (!in_array(null, $quarters, true)) {
        $final_grade = calculate_final_grade($quarters['Q1'], $quarters['Q2'], $quarters['Q3'], $quarters['Q4']);
        $remarks = get_ph_remarks($final_grade);
        
        $stmt = $conn->prepare("
            INSERT INTO tbl_grades (student_id, subject_id, teacher_account_id, grading_period, grade, remarks)
            VALUES (?, ?, ?, 'Final', ?, ?)
            ON DUPLICATE KEY UPDATE 
                grade = VALUES(grade),
                remarks = VALUES(remarks),
                teacher_account_id = VALUES(teacher_account_id)
        ");
        $stmt->bind_param("iidsd", $student_id, $subject_id, $teacher_id, $final_grade, $remarks);
        $stmt->execute();
        $stmt->close();
    }
}

function calculate_final_grade($q1, $q2, $q3, $q4) {
    $grades = array_filter([$q1, $q2, $q3, $q4], function($g) {
        return $g !== null && $g > 0;
    });
    
    if (empty($grades)) return null;
    
    return array_sum($grades) / count($grades);
}

/* =========================
   FETCH STUDENT GRADES FOR VIEW - CHECK ENROLLMENTS
========================= */
$class_students = [];
$subject_id_for_view = null;
$section_id_for_view = null;
$subject_name = "";
$section_name = "";
$level_name = "";

if (isset($_GET['view_class'])) {
    $subject_id_for_view = intval($_GET['subject_id']);
    $section_id_for_view = intval($_GET['section_id']);
    
    // Verify teacher is assigned to this class
    $check_assignment = $conn->prepare("
        SELECT assignment_id 
        FROM tbl_teacher_assignments 
        WHERE teacher_account_id = ? AND subject_id = ? AND section_id = ?
    ");
    $check_assignment->bind_param("iii", $teacher_id, $subject_id_for_view, $section_id_for_view);
    $check_assignment->execute();
    $check_assignment->store_result();
    
    if ($check_assignment->num_rows > 0) {
        // Fetch students enrolled in this subject and section
        $stmt = $conn->prepare("
            SELECT 
                s.student_id,
                a.first_name,
                a.last_name,
                MAX(CASE WHEN g.grading_period = 'Q1' THEN g.grade END) as q1_grade,
                MAX(CASE WHEN g.grading_period = 'Q2' THEN g.grade END) as q2_grade,
                MAX(CASE WHEN g.grading_period = 'Q3' THEN g.grade END) as q3_grade,
                MAX(CASE WHEN g.grading_period = 'Q4' THEN g.grade END) as q4_grade,
                MAX(CASE WHEN g.grading_period = 'Final' THEN g.grade END) as final_grade,
                MAX(CASE WHEN g.grading_period = 'Final' THEN g.remarks END) as remarks
            FROM tbl_students s
            JOIN tbl_accounts a ON s.account_id = a.account_id
            JOIN tbl_subject_enrollments se ON s.student_id = se.student_id 
            LEFT JOIN tbl_grades g ON g.student_id = s.student_id AND g.subject_id = ?
            WHERE s.section_id = ? AND se.subject_id = ?
            GROUP BY s.student_id, a.first_name, a.last_name
            ORDER BY a.last_name, a.first_name
        ");
        $stmt->bind_param("iii", $subject_id_for_view, $section_id_for_view, $subject_id_for_view);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) while ($row = $res->fetch_assoc()) $class_students[] = $row;
        $stmt->close();
        
        // Get subject and section details for display
        $stmt_info = $conn->prepare("
            SELECT s.subject_name, sec.section_name, yl.level_name
            FROM tbl_subjects s
            JOIN tbl_sections sec ON sec.section_id = ?
            JOIN tbl_yearlevels yl ON sec.year_level_id = yl.year_level_id
            WHERE s.subject_id = ?
        ");
        $stmt_info->bind_param("ii", $section_id_for_view, $subject_id_for_view);
        $stmt_info->execute();
        $info_result = $stmt_info->get_result();
        if ($info_row = $info_result->fetch_assoc()) {
            $subject_name = $info_row['subject_name'];
            $section_name = $info_row['section_name'];
            $level_name = $info_row['level_name'];
        }
        $stmt_info->close();
    } else {
        $error_msg = "You are not assigned to this class.";
    }
    $check_assignment->close();
}

// --- Feedback Handling ---
$feedback_success = "";
$feedback_error = "";

if (isset($_POST['submit_feedback'])) {
    $feedback = trim($_POST['feedback']);
    if (!empty($feedback)) {
        $stmt = $conn->prepare("INSERT INTO tbl_feedbacks (account_id, feedback_text) VALUES (?, ?)");
        $stmt->bind_param("is", $teacher_id, $feedback);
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
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>EduTrack - Teacher Dashboard</title>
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

        /* Submenu */
        .submenu {
            list-style: none;
            background: rgba(0, 0, 0, 0.1);
            margin-top: 0;
            padding-left: 0;
            display: none;
        }

        .has-submenu.active .submenu {
            display: block;
        }

        .has-submenu > a::after {
            content: '\f078';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            float: right;
            font-size: .8rem;
            transition: transform .3s;
        }

        .has-submenu.active > a::after {
            transform: rotate(180deg);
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

        /* Badges */
        .subject-badge {
            background: var(--accent);
            color: #fff;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: .8rem;
            font-weight: 500;
        }

        .grade-level-badge {
            background: var(--secondary);
            color: #fff;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: .9rem;
            font-weight: 500;
        }

        .average-badge {
            font-weight: bold;
            padding: 5px 10px;
            border-radius: 4px;
        }

        /* Inputs */
        .grade-input {
            width: 100%;
            max-width: 80px;
            text-align: center;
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

        /* Grades Table */
        .grade-cell {
            position: relative;
        }

        .grade-cell:hover {
            background-color: #f8f9fa;
            cursor: pointer;
        }

        .quarter-header {
            background-color: #e9ecef;
            font-weight: bold;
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
            
            .feedback-btn {
                bottom: 15px;
                right: 15px;
                width: 50px;
                height: 50px;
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
    </style>
</head>
<body>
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
                <li><a href="teacher_dashboard.php" class="<?= !isset($_GET['view_class']) ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li class="has-submenu <?= isset($_GET['view_class']) ? 'active' : '' ?>">
                    <a href="#"><i class="fas fa-book"></i> My Classes</a>
                    <ul class="submenu">
                        <?php foreach ($assigned_classes as $class): ?>
                            <li>
                                <a href="?view_class=1&subject_id=<?= $class['subject_id'] ?>&section_id=<?= $class['section_id'] ?>" 
                                   class="<?= (isset($_GET['subject_id']) && $_GET['subject_id'] == $class['subject_id']) ? 'active' : '' ?>">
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
                <li><a href="teacher_activity.php"><i class="fas fa-tasks"></i> Upload Activity</a></li>
                <li><a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a></li>
                <li><a href="feedbacks.php" class="sidebar-feedback"><i class="fas fa-comment-dots"></i> Feedback</a></li>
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
                            <h1>Welcome, <?= htmlspecialchars(explode(" ", $teacher_name)[0]) ?>!</h1>
                            <p>Manage your classes, input grades, and track student progress using the Philippine grading system.</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-chalkboard-teacher"></i>
                        </div>
                    </div>
                </div>

                <?php if(isset($success_msg)): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($success_msg) ?></div>
                <?php endif; ?>
                <?php if(isset($error_msg)): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error_msg) ?></div>
                <?php endif; ?>

                <!-- Philippine Grading Scale Info -->
                <div class="card mb-4">
                    <div class="card-header">
                        <div class="card-icon blue">
                            <i class="fas fa-info-circle"></i>
                        </div>
                        <div>
                            <div class="card-title">Philippine Grading Scale</div>
                            <div class="card-subtitle">Official grading system reference</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <span class="badge bg-success">90-100</span> Outstanding
                            </div>
                            <div class="col-md-3 mb-2">
                                <span class="badge bg-primary">85-89</span> Very Satisfactory
                            </div>
                            <div class="col-md-3 mb-2">
                                <span class="badge bg-info">80-84</span> Satisfactory
                            </div>
                            <div class="col-md-3 mb-2">
                                <span class="badge bg-warning">75-79</span> Fairly Satisfactory
                            </div>
                        </div>
                        <div class="row mt-2">
                            <div class="col-md-12">
                                <span class="badge bg-danger">Below 75</span> Did Not Meet Expectations
                            </div>
                        </div>
                    </div>
                </div>

                <!-- My Classes Overview -->
                <?php if (!isset($_GET['view_class'])): ?>
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon purple">
                                <i class="fas fa-book"></i>
                            </div>
                            <div>
                                <div class="card-title">My Classes</div>
                                <div class="card-subtitle"><?= count($assigned_classes) ?> Classes Assigned</div>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (empty($assigned_classes)): ?>
                                <div class="alert alert-info">You haven't been assigned to any classes yet.</div>
                            <?php else: ?>
                                <div class="dashboard-grid">
                                    <?php foreach ($assigned_classes as $class): ?>
                                        <div class="card">
                                            <div class="card-body text-center">
                                                <h5 class="card-title"><?= htmlspecialchars($class['subject_name']) ?></h5>
                                                <p class="card-text">
                                                    <?= htmlspecialchars($class['level_name']) ?> - 
                                                    <?= htmlspecialchars($class['section_name']) ?>
                                                </p>
                                                <a href="?view_class=1&subject_id=<?= $class['subject_id'] ?>&section_id=<?= $class['section_id'] ?>" 
                                                   class="btn btn-primary">
                                                    <i class="fas fa-user-graduate"></i> View Class
                                                </a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Class Grades Management -->
                <?php if (isset($_GET['view_class']) && !empty($class_students)): ?>
                    <div class="card mt-4">
                        <div class="card-header">
                            <div class="card-icon cyan">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <div>
                                <div class="card-title">
                                    <?= htmlspecialchars($subject_name) ?> - 
                                    <?= htmlspecialchars($level_name) ?> 
                                    <?= htmlspecialchars($section_name) ?>
                                </div>
                                <div class="card-subtitle">Grade Management - <?= count($class_students) ?> Students</div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th rowspan="2">Student</th>
                                            <th colspan="4" class="text-center quarter-header">Quarterly Grades</th>
                                            <th rowspan="2">Final Grade</th>
                                            <th rowspan="2">Remarks</th>
                                            <th rowspan="2">Actions</th>
                                        </tr>
                                        <tr>
                                            <th class="quarter-header">Q1</th>
                                            <th class="quarter-header">Q2</th>
                                            <th class="quarter-header">Q3</th>
                                            <th class="quarter-header">Q4</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($class_students as $student): ?>
                                            <?php
                                            $final_grade = $student['final_grade'] ?? null;
                                            $remarks = $student['remarks'] ?? ($final_grade ? get_ph_remarks($final_grade) : null);
                                            $remarks_class = $remarks ? get_ph_remarks_class($remarks) : 'bg-light';
                                            ?>
                                            <tr>
                                                <td>
                                                    <strong><?= htmlspecialchars($student['last_name']) ?>, <?= htmlspecialchars($student['first_name']) ?></strong>
                                                </td>
                                                
                                                <!-- Quarterly Grades -->
                                                <?php foreach (['q1_grade', 'q2_grade', 'q3_grade', 'q4_grade'] as $quarter): ?>
                                                    <td class="grade-cell text-center" 
                                                        onclick="openQuarterGradesModal(
                                                            <?= $student['student_id'] ?>, 
                                                            <?= $subject_id_for_view ?>,
                                                            '<?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>',
                                                            <?= $student['q1_grade'] ?? 'null' ?>,
                                                            <?= $student['q2_grade'] ?? 'null' ?>,
                                                            <?= $student['q3_grade'] ?? 'null' ?>,
                                                            <?= $student['q4_grade'] ?? 'null' ?>
                                                        )">
                                                        <?php if ($student[$quarter]): ?>
                                                            <span class="badge <?= get_ph_remarks_class(get_ph_remarks($student[$quarter])) ?>">
                                                                <?= number_format($student[$quarter], 1) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endforeach; ?>
                                                
                                                <!-- Final Grade -->
                                                <td class="text-center">
                                                    <?php if ($final_grade): ?>
                                                        <span class="badge <?= $remarks_class ?>">
                                                            <?= number_format($final_grade, 1) ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                
                                                <!-- Remarks -->
                                                <td class="text-center">
                                                    <?php if ($remarks): ?>
                                                        <span class="badge <?= $remarks_class ?>">
                                                            <?= $remarks ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                
                                                <!-- Actions -->
                                                <td class="text-center">
                                                    <button class="btn btn-sm btn-outline-primary"
                                                        onclick="openQuarterGradesModal(
                                                            <?= $student['student_id'] ?>,
                                                            <?= $subject_id_for_view ?>,
                                                            '<?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>',
                                                            <?= $student['q1_grade'] ?? 'null' ?>,
                                                            <?= $student['q2_grade'] ?? 'null' ?>,
                                                            <?= $student['q3_grade'] ?? 'null' ?>,
                                                            <?= $student['q4_grade'] ?? 'null' ?>
                                                        )">
                                                        <i class="fas fa-edit"></i> Edit Grades
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="ph-scale mt-3">
                                <small class="text-muted">
                                    <strong>Grading Scale:</strong> 
                                    90-100 (Outstanding) | 85-89 (Very Satisfactory) | 80-84 (Satisfactory) | 
                                    75-79 (Fairly Satisfactory) | Below 75 (Did Not Meet Expectations)
                                </small>
                            </div>
                        </div>
                    </div>
                <?php elseif (isset($_GET['view_class']) && empty($class_students)): ?>
                    <div class="alert alert-warning">
                        No students enrolled in this subject or you don't have permission to view this class.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Feedback Button -->
    <div class="feedback-btn" data-bs-toggle="modal" data-bs-target="#feedbackModal">
        <i class="fas fa-comment-dots"></i>
    </div>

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

    <!-- Quarterly Grades Modal (All in One) -->
    <div class="modal fade" id="quarterGradesModal" tabindex="-1" aria-labelledby="quarterGradesModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="student_id" id="modalStudentId">
                    <input type="hidden" name="subject_id" id="modalSubjectId">
                    <input type="hidden" name="submit_quarter_grades" value="1">

                    <div class="modal-header">
                        <h5 class="modal-title" id="quarterGradesModalLabel">Input Quarterly Grades</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Student</label>
                            <input type="text" class="form-control" id="modalStudentName" readonly>
                        </div>

                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label">Q1</label>
                                <input type="number" class="form-control quarter-grade" name="q1" id="modalQ1" min="0" max="100" step="0.1">
                            </div>
                            <div class="col-6">
                                <label class="form-label">Q2</label>
                                <input type="number" class="form-control quarter-grade" name="q2" id="modalQ2" min="0" max="100" step="0.1">
                            </div>
                            <div class="col-6">
                                <label class="form-label">Q3</label>
                                <input type="number" class="form-control quarter-grade" name="q3" id="modalQ3" min="0" max="100" step="0.1">
                            </div>
                            <div class="col-6">
                                <label class="form-label">Q4</label>
                                <input type="number" class="form-control quarter-grade" name="q4" id="modalQ4" min="0" max="100" step="0.1">
                            </div>
                        </div>

                        <div class="mt-3">
                            <label class="form-label">Final Grade</label>
                            <input type="text" class="form-control" id="modalFinalGrade" readonly>
                        </div>
                        <div class="mt-2">
                            <label class="form-label">Remarks</label>
                            <input type="text" class="form-control" id="modalRemarks" readonly>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Grades</button>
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
        });

        // Submenu toggle
        document.querySelectorAll('.has-submenu > a').forEach(a => {
            a.addEventListener('click', e => {
                e.preventDefault();
                a.parentElement.classList.toggle('active');
            });
        });

        // Quarterly Grades Modal
        function openQuarterGradesModal(studentId, subjectId, studentName, q1, q2, q3, q4) {
            document.getElementById('modalStudentId').value = studentId;
            document.getElementById('modalSubjectId').value = subjectId;
            document.getElementById('modalStudentName').value = studentName;

            document.getElementById('modalQ1').value = q1 !== null ? q1 : '';
            document.getElementById('modalQ2').value = q2 !== null ? q2 : '';
            document.getElementById('modalQ3').value = q3 !== null ? q3 : '';
            document.getElementById('modalQ4').value = q4 !== null ? q4 : '';

            calculateFinalGrade(); // initial calculation

            var modal = new bootstrap.Modal(document.getElementById('quarterGradesModal'));
            modal.show();
        }

        // Calculate final grade & remarks
        function calculateFinalGrade() {
            const q1 = parseFloat(document.getElementById('modalQ1').value) || 0;
            const q2 = parseFloat(document.getElementById('modalQ2').value) || 0;
            const q3 = parseFloat(document.getElementById('modalQ3').value) || 0;
            const q4 = parseFloat(document.getElementById('modalQ4').value) || 0;

            const grades = [q1,q2,q3,q4].filter(g => g>0);
            const finalGrade = grades.length > 0 ? (grades.reduce((a,b)=>a+b,0)/grades.length).toFixed(2) : '';

            document.getElementById('modalFinalGrade').value = finalGrade;

            let remarks = '';
            if(finalGrade !== '') {
                const g = parseFloat(finalGrade);
                if(g >= 90) remarks = 'Outstanding';
                else if(g >= 85) remarks = 'Very Satisfactory';
                else if(g >= 80) remarks = 'Satisfactory';
                else if(g >= 75) remarks = 'Fairly Satisfactory';
                else remarks = 'Did Not Meet Expectations';
            }
            document.getElementById('modalRemarks').value = remarks;
        }

        // Bind input events
        document.querySelectorAll('.quarter-grade').forEach(input => {
            input.addEventListener('input', calculateFinalGrade);
        });

        // Clamp inputs 0-100
        document.addEventListener('input', function(e) {
            if (e.target.type === 'number' && e.target.max === '100') {
                const v = parseFloat(e.target.value);
                if (!isNaN(v)) {
                    if (v > 100) e.target.value = 100;
                    if (v < 0) e.target.value = 0;
                }
            }
        });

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

        // Prevent default behavior for sidebar feedback link
        document.querySelectorAll('.sidebar-feedback').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>