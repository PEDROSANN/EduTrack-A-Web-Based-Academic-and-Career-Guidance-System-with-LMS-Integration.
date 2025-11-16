<?php
session_start();
require 'db_connect.php';

// Ensure only logged-in students can access
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

$account_id = $_SESSION['account_id'];

// Fetch student_id and current grade level (year_level_id)
$sql = "SELECT s.student_id, s.year_level_id, yl.level_name, s.lrn, a.first_name, a.last_name
        FROM tbl_students s 
        LEFT JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id 
        LEFT JOIN tbl_accounts a ON s.account_id = a.account_id
        WHERE s.account_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $account_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

if ($student) {
    $student_id = $student['student_id'];
    $current_grade_level = $student['year_level_id'];
    $current_level_name = $student['level_name'];
    $student_name = $student['first_name'] . ' ' . $student['last_name'];
    $student_lrn = $student['lrn'];

    // Get current academic year
    $current_year = date('Y');
    $current_month = date('n');
    if ($current_month >= 6) {
        $academic_year = $current_year . '-' . ($current_year + 1);
    } else {
        $academic_year = ($current_year - 1) . '-' . $current_year;
    }

    // Check if grade_level and academic_year columns exist
    $check_columns_sql = "SHOW COLUMNS FROM tbl_grades LIKE 'grade_level'";
    $result = $conn->query($check_columns_sql);
    $grade_level_column_exists = $result->num_rows > 0;

    $check_columns_sql = "SHOW COLUMNS FROM tbl_grades LIKE 'academic_year'";
    $result = $conn->query($check_columns_sql);
    $academic_year_column_exists = $result->num_rows > 0;

    // Build the main query to get the LATEST grades for each subject and grading period
    if ($grade_level_column_exists && $academic_year_column_exists) {
        // If columns exist, use them to filter
        $query = "
            SELECT 
                s.subject_id,
                s.subject_name,
                -- Get the latest Q1 grade
                (SELECT g1.grade FROM tbl_grades g1 
                 WHERE g1.student_id = g.student_id 
                 AND g1.subject_id = g.subject_id 
                 AND g1.grading_period = 'Q1'
                 AND g1.grade_level = ?
                 AND g1.academic_year = ?
                 ORDER BY g1.date_recorded DESC LIMIT 1) AS q1,
                
                -- Get the latest Q2 grade
                (SELECT g2.grade FROM tbl_grades g2 
                 WHERE g2.student_id = g.student_id 
                 AND g2.subject_id = g.subject_id 
                 AND g2.grading_period = 'Q2'
                 AND g2.grade_level = ?
                 AND g2.academic_year = ?
                 ORDER BY g2.date_recorded DESC LIMIT 1) AS q2,
                
                -- Get the latest Q3 grade
                (SELECT g3.grade FROM tbl_grades g3 
                 WHERE g3.student_id = g.student_id 
                 AND g3.subject_id = g.subject_id 
                 AND g3.grading_period = 'Q3'
                 AND g3.grade_level = ?
                 AND g3.academic_year = ?
                 ORDER BY g3.date_recorded DESC LIMIT 1) AS q3,
                
                -- Get the latest Q4 grade
                (SELECT g4.grade FROM tbl_grades g4 
                 WHERE g4.student_id = g.student_id 
                 AND g4.subject_id = g.subject_id 
                 AND g4.grading_period = 'Q4'
                 AND g4.grade_level = ?
                 AND g4.academic_year = ?
                 ORDER BY g4.date_recorded DESC LIMIT 1) AS q4,
                
                -- Get the latest Midterm grade
                (SELECT g5.grade FROM tbl_grades g5 
                 WHERE g5.student_id = g.student_id 
                 AND g5.subject_id = g.subject_id 
                 AND g5.grading_period = 'Midterm'
                 AND g5.grade_level = ?
                 AND g5.academic_year = ?
                 ORDER BY g5.date_recorded DESC LIMIT 1) AS midterm,
                
                -- Get the latest Final grade
                (SELECT g6.grade FROM tbl_grades g6 
                 WHERE g6.student_id = g.student_id 
                 AND g6.subject_id = g.subject_id 
                 AND g6.grading_period = 'Final'
                 AND g6.grade_level = ?
                 AND g6.academic_year = ?
                 ORDER BY g6.date_recorded DESC LIMIT 1) AS final,
                
                MAX(CONCAT(COALESCE(a.first_name,''),' ',COALESCE(a.last_name,''))) AS teacher_name,
                MAX(g.date_recorded) AS date_recorded
            FROM tbl_grades g
            LEFT JOIN tbl_subjects s ON g.subject_id = s.subject_id
            LEFT JOIN tbl_accounts a ON g.teacher_account_id = a.account_id
            WHERE g.student_id = ?
            AND g.grade_level = ?
            AND g.academic_year = ?
            GROUP BY s.subject_id, s.subject_name
            ORDER BY s.subject_name ASC
        ";
        $stmt = $conn->prepare($query);
        // Bind parameters for all the subqueries and main query
        $stmt->bind_param("iisiisiisiisiisii", 
            $current_grade_level, $academic_year,  // Q1
            $current_grade_level, $academic_year,  // Q2
            $current_grade_level, $academic_year,  // Q3
            $current_grade_level, $academic_year,  // Q4
            $current_grade_level, $academic_year,  // Midterm
            $current_grade_level, $academic_year,  // Final
            $student_id, $current_grade_level, $academic_year  // Main query
        );
    } else {
        // If columns don't exist, use the student's current subjects
        $query = "
            SELECT 
                s.subject_id,
                s.subject_name,
                -- Get the latest Q1 grade
                (SELECT g1.grade FROM tbl_grades g1 
                 WHERE g1.student_id = g.student_id 
                 AND g1.subject_id = g.subject_id 
                 AND g1.grading_period = 'Q1'
                 ORDER BY g1.date_recorded DESC LIMIT 1) AS q1,
                
                -- Get the latest Q2 grade
                (SELECT g2.grade FROM tbl_grades g2 
                 WHERE g2.student_id = g.student_id 
                 AND g2.subject_id = g.subject_id 
                 AND g2.grading_period = 'Q2'
                 ORDER BY g2.date_recorded DESC LIMIT 1) AS q2,
                
                -- Get the latest Q3 grade
                (SELECT g3.grade FROM tbl_grades g3 
                 WHERE g3.student_id = g.student_id 
                 AND g3.subject_id = g.subject_id 
                 AND g3.grading_period = 'Q3'
                 ORDER BY g3.date_recorded DESC LIMIT 1) AS q3,
                
                -- Get the latest Q4 grade
                (SELECT g4.grade FROM tbl_grades g4 
                 WHERE g4.student_id = g.student_id 
                 AND g4.subject_id = g.subject_id 
                 AND g4.grading_period = 'Q4'
                 ORDER BY g4.date_recorded DESC LIMIT 1) AS q4,
                
                -- Get the latest Midterm grade
                (SELECT g5.grade FROM tbl_grades g5 
                 WHERE g5.student_id = g.student_id 
                 AND g5.subject_id = g.subject_id 
                 AND g5.grading_period = 'Midterm'
                 ORDER BY g5.date_recorded DESC LIMIT 1) AS midterm,
                
                -- Get the latest Final grade
                (SELECT g6.grade FROM tbl_grades g6 
                 WHERE g6.student_id = g.student_id 
                 AND g6.subject_id = g.subject_id 
                 AND g6.grading_period = 'Final'
                 ORDER BY g6.date_recorded DESC LIMIT 1) AS final,
                
                MAX(CONCAT(COALESCE(a.first_name,''),' ',COALESCE(a.last_name,''))) AS teacher_name,
                MAX(g.date_recorded) AS date_recorded
            FROM tbl_grades g
            LEFT JOIN tbl_subjects s ON g.subject_id = s.subject_id
            LEFT JOIN tbl_accounts a ON g.teacher_account_id = a.account_id
            WHERE g.student_id = ?
            AND s.year_level_id = ?
            GROUP BY s.subject_id, s.subject_name
            ORDER BY s.subject_name ASC
        ";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $student_id, $current_grade_level);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $grades_data = [];
    while ($row = $result->fetch_assoc()) {
        $grades_data[] = $row;
    }
    
} else {
    $grades_data = [];
    $current_level_name = "Unknown";
    $academic_year = date('Y') . '-' . (date('Y') + 1);
    $student_name = $_SESSION['fullname'] ?? 'Student';
    $student_lrn = 'N/A';
    $student_id = 0;
    $current_grade_level = 0;
}

// --- Feedback Handling ---
$feedback_success = "";
$feedback_error = "";

if (isset($_POST['submit_feedback'])) {
    $feedback = trim($_POST['feedback']);
    if (!empty($feedback)) {
        $stmt = $conn->prepare("INSERT INTO tbl_feedbacks (account_id, feedback_text) VALUES (?, ?)");
        $stmt->bind_param("is", $account_id, $feedback);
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
    <title>EduTrack - My Grades</title>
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
            justify-content: space-between;
        }

        .card-header-content {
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

        .card-icon.purple {
            background: #f3e5f5;
            color: #9c27b0;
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

        .badge-danger {
            background: var(--danger);
            color: white;
        }

        /* Print Button */
        .print-btn {
            background: var(--accent);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .print-btn:hover {
            background: #17a08c;
            transform: translateY(-2px);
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
                gap: 10px;
            }
            
            .card-header-content {
                flex-direction: column;
                text-align: center;
            }
            
            .card-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .feedback-btn {
                bottom: 15px;
                right: 15px;
                width: 50px;
                height: 50px;
            }
            
            th, td {
                padding: 8px 10px;
                font-size: 0.9rem;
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
                <button class="btn btn-light btn-sm me-2" onclick="openPrintView()">
                    <i class="fas fa-print"></i>
                </button>
                <div class="user-avatar"><?= substr($_SESSION['fullname'], 0, 1) ?></div>
                <div class="user-name"><?= htmlspecialchars(explode(" ", $_SESSION['fullname'])[0]) ?></div>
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
                <li><a href="student_dashboard.php" class=""><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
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
                            <h1>Your Academic Performance</h1>
                            <p>View and track your grades by subject</p>
                            <?php if (isset($current_level_name) && isset($academic_year)): ?>
                                <small>Showing grades for <?= htmlspecialchars($current_level_name) ?> - Academic Year <?= $academic_year ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                    </div>
                </div>

                <!-- Grades Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-header-content">
                            <div class="card-icon purple">
                                <i class="fas fa-award"></i>
                            </div>
                            <div>
                                <div class="card-title">Grade Records</div>
                                <div class="card-subtitle">All subjects with quarterly, midterm, final, and computed final grade</div>
                            </div>
                        </div>
                        <button class="btn btn-primary d-none d-md-flex print-btn" onclick="openPrintView()">
                            <i class="fas fa-print"></i> Print Records
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($grades_data)): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Subject</th>
                                            <th>Q1</th>
                                            <th>Q2</th>
                                            <th>Q3</th>
                                            <th>Q4</th>
                                            <th>Final</th>
                                            <th>Final Grade</th>
                                            <th>Remarks</th>
                                            <th>Teacher</th>
                                            <th>Date Recorded</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php
                                    $total_final_grade = 0;
                                    $subjects_count = 0;
                                    
                                    foreach ($grades_data as $grade):
                                        // Collect numeric quarters
                                        $grades_array = array_filter([
                                            $grade['q1'], $grade['q2'], $grade['q3'], $grade['q4']
                                        ], fn($v) => $v !== null && $v !== '');

                                        $quarter_avg = !empty($grades_array) ? array_sum($grades_array) / count($grades_array) : null;

                                        $final_grade = $grade['final'] ?? $quarter_avg;
                                        $final_grade = $final_grade !== null ? round($final_grade, 2) : '-';

                                        $remarks = ($final_grade !== '-' && $final_grade >= 75) ? 'Passed' : 'Failed';
                                        
                                        // Calculate for general average
                                        if ($final_grade !== '-') {
                                            $total_final_grade += $final_grade;
                                            $subjects_count++;
                                        }
                                    ?>
                                        <tr>
                                            <td><?= htmlspecialchars($grade['subject_name']) ?></td>
                                            <td><?= htmlspecialchars($grade['q1'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($grade['q2'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($grade['q3'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($grade['q4'] ?? '-') ?></td>
                                            <td><?= htmlspecialchars($grade['final'] ?? '-') ?></td>
                                            <td><strong><?= $final_grade ?></strong></td>
                                            <td>
                                                <?php if ($remarks === 'Passed'): ?>
                                                    <span class="badge badge-success">Passed</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger">Failed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($grade['teacher_name'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($grade['date_recorded']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                    <?php if ($subjects_count > 0): ?>
                                    <tfoot>
                                        <tr style="background: #f8f9fa;">
                                            <td colspan="6"><strong>General Average</strong></td>
                                            <td><strong><?= round($total_final_grade / $subjects_count, 2) ?></strong></td>
                                            <td>
                                                <strong class="<?= ($total_final_grade / $subjects_count) >= 75 ? 'text-success' : 'text-danger' ?>">
                                                    <?= ($total_final_grade / $subjects_count) >= 75 ? 'PASSED' : 'FAILED' ?>
                                                </strong>
                                            </td>
                                            <td colspan="2"></td>
                                        </tr>
                                    </tfoot>
                                    <?php endif; ?>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                No grades recorded for <?= $current_level_name ?? 'current grade level' ?> in Academic Year <?= $academic_year ?? 'current' ?>.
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
        // Function to open print view in new window
        function openPrintView() {
            const studentId = <?= $student_id ?? 0 ?>;
            const gradeLevel = <?= $current_grade_level ?? 0 ?>;
            const semester = 'all'; // Students don't have semester filter, so use 'all'
            
            window.open(`print_grades.php?student_id=${studentId}&grade_level=${gradeLevel}&semester=${semester}`, '_blank', 'width=1000,height=700');
        }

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