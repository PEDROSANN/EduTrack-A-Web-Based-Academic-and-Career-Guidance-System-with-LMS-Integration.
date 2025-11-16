<?php
session_start();
require 'db_connect.php';

// Ensure only logged-in students can access
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

// Fetch student_id
$account_id = $_SESSION['account_id'];
$stmt = $conn->prepare("SELECT student_id FROM tbl_students WHERE account_id = ?");
$stmt->bind_param("i", $account_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows !== 1) {
    die("Student record not found.");
}
$student_id = $result->fetch_assoc()['student_id'];
$stmt->close();

// Fetch totals
$sql_totals = "
    SELECT COALESCE(SUM(lecture_units),0) AS total_lecture,
           COALESCE(SUM(lab_units),0) AS total_lab
    FROM tbl_subject_enrollments
    WHERE student_id = ?";
$stmt2 = $conn->prepare($sql_totals);
$stmt2->bind_param("i", $student_id);
$stmt2->execute();
$totals = $stmt2->get_result()->fetch_assoc();
$stmt2->close();

// Fetch enrolled subjects
$sql_list = "
    SELECT s.subject_name, e.lecture_units, e.lab_units
    FROM tbl_subject_enrollments e
    JOIN tbl_subjects s ON e.subject_id = s.subject_id
    WHERE e.student_id = ?
    ORDER BY s.subject_name";
$stmt3 = $conn->prepare($sql_list);
$stmt3->bind_param("i", $student_id);
$stmt3->execute();
$subjects = $stmt3->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt3->close();

// Fetch career test results for this student
$career_data = [
    'questions_answered' => 0,
    'suggested_strand' => 'Not taken',
    'possible_courses' => 'Take the test to see recommendations'
];

$career_sql = "SELECT recommended_track, date_taken 
               FROM tbl_career_results 
               WHERE student_id = ? 
               ORDER BY date_taken DESC 
               LIMIT 1";
$career_stmt = $conn->prepare($career_sql);
$career_stmt->bind_param("i", $student_id);
$career_stmt->execute();
$career_result = $career_stmt->get_result();

if ($career_result->num_rows > 0) {
    $career_row = $career_result->fetch_assoc();
    $career_data['suggested_strand'] = $career_row['recommended_track'];
    $career_data['questions_answered'] = 5; // Assuming 5 questions in the test
    
    // Map strands to possible courses
    $courses_mapping = [
        "STEM" => "Engineering, Nursing, IT",
        "ABM" => "Business, Accounting, Management",
        "HUMSS" => "Education, Law, Psychology",
        "TVL" => "Tech-Voc, Hospitality, Automotive"
    ];
    
    $career_data['possible_courses'] = $courses_mapping[$career_row['recommended_track']] ?? "Various fields";
}
$career_stmt->close();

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

// Fetch grades data
$semesters_query = "SELECT s.semester_id, s.semester_name, s.academic_year, 
                   q.quarter_id, q.quarter_name
                   FROM tbl_semesters s
                   LEFT JOIN tbl_quarters q ON s.semester_id = q.semester_id
                   ORDER BY s.start_date DESC, q.start_date DESC";
$semesters_result = $conn->query($semesters_query);
$grades_data = [];
$current_semester = null;

if ($semesters_result->num_rows > 0) {
    while ($row = $semesters_result->fetch_assoc()) {
        if ($current_semester != $row['semester_id']) {
            $current_semester = $row['semester_id'];
            $grades_data[$current_semester] = [
                'semester_name' => $row['semester_name'],
                'academic_year' => $row['academic_year'],
                'quarters' => []
            ];
        }
        
        if ($row['quarter_id']) {
            $grades_query = "SELECT s.subject_name, g.grade, g.remarks
                           FROM tbl_grades g
                           JOIN tbl_subjects s ON g.subject_id = s.subject_id
                           WHERE g.student_id = ? AND g.quarter_id = ?
                           ORDER BY s.subject_name";
            $stmt = $conn->prepare($grades_query);
            $stmt->bind_param("ii", $student_id, $row['quarter_id']);
            $stmt->execute();
            $grades_result = $stmt->get_result();
            $quarter_grades = [];
            
            while ($grade = $grades_result->fetch_assoc()) {
                $quarter_grades[] = $grade;
            }
            
            $grades_data[$current_semester]['quarters'][$row['quarter_id']] = [
                'quarter_name' => $row['quarter_name'],
                'grades' => $quarter_grades
            ];
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Student Dashboard</title>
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

        /* Tabs */
        .tabs {
            display: flex;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            flex-wrap: wrap;
            gap: 5px;
        }

        .tab {
            padding: 10px 20px;
            background: none;
            border: none;
            cursor: pointer;
            font-weight: 500;
            color: #555;
            border-radius: var(--radius) var(--radius) 0 0;
            transition: all 0.3s;
            margin-right: 5px;
            min-height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .tab.active {
            background: var(--secondary);
            color: white;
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
            
            .tabs {
                flex-direction: column;
            }
            
            .tab {
                margin-right: 0;
                margin-bottom: 5px;
                border-radius: var(--radius);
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
                            <h1>Welcome, <?= htmlspecialchars(explode(" ", $_SESSION['fullname'])[0]) ?>!</h1>
                            <p>Track your academic progress and manage your learning journey</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                    </div>
                </div>

                <!-- Navigation Tabs -->
                <div class="tabs">
                    <button class="tab active" onclick="showTab('dashboard')">Dashboard</button>
                    <button class="tab" onclick="showTab('grades')">Grades</button>
                </div>

                <!-- Dashboard Section -->
                <div id="dashboard-tab" class="tab-content">
                    <div class="dashboard-grid">
                        <!-- Enrolled Units Card -->
                        <div class="card" onclick="toggleEnrolledList()">
                            <div class="card-header">
                                <div class="card-icon blue">
                                    <i class="fas fa-book"></i>
                                </div>
                                <div>
                                    <div class="card-title">Enrolled Units</div>
                                    <div class="card-subtitle"><?= $totals['total_lecture'] + $totals['total_lab'] ?> Total Units</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="metric">
                                    <div class="metric-label">Lecture Units</div>
                                    <div class="metric-value"><?= $totals['total_lecture'] ?></div>
                                </div>
                                <div class="metric">
                                    <div class="metric-label">Laboratory Units</div>
                                    <div class="metric-value"><?= $totals['total_lab'] ?></div>
                                </div>
                                <button class="tab" style="width:100%; margin-top:10px;" onclick="toggleEnrolledList()">View Subjects</button>
                                <div class="enrolled-list hidden" id="enrolledList">
                                    <?php if (empty($subjects)): ?>
                                        <p class="text-muted">No subjects enrolled yet.</p>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Subject</th>
                                                        <th>Lecture</th>
                                                        <th>Lab</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($subjects as $sub): ?>
                                                        <tr>
                                                            <td><?= htmlspecialchars($sub['subject_name']) ?></td>
                                                            <td><?= $sub['lecture_units'] ?></td>
                                                            <td><?= $sub['lab_units'] ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- GWA Card -->
                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon purple">
                                    <i class="fas fa-award"></i>
                                </div>
                                <div>
                                    <div class="card-title">GWA This Semester</div>
                                    <div class="card-subtitle">---</div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="metric">
                                    <div class="metric-label">Highest Grade</div>
                                    <div class="metric-value">---</div>
                                </div>
                                <div class="metric">
                                    <div class="metric-label">Lowest Grade</div>
                                    <div class="metric-value">---</div>
                                </div>
                            </div>
                        </div>

                        <!-- Career Test Card -->
                        <a href="careerpath.php" class="text-decoration-none">
                            <div class="card">
                                <div class="card-header">
                                    <div class="card-icon cyan">
                                        <i class="fas fa-clipboard-check"></i>
                                    </div>
                                    <div>
                                        <div class="card-title">Career Test</div>
                                        <div class="card-subtitle">Discover your SHS strand & course</div>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="metric">
                                        <div class="metric-label">Questions Answered</div>
                                        <div class="metric-value"><?= $career_data['questions_answered'] ?></div>
                                    </div>
                                    <div class="metric">
                                        <div class="metric-label">Suggested Strand</div>
                                        <div class="metric-value"><?= $career_data['suggested_strand'] ?></div>
                                    </div>
                                    <div class="metric">
                                        <div class="metric-label">Possible Courses</div>
                                        <div class="metric-value"><?= $career_data['possible_courses'] ?></div>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- Grades Section -->
                <div id="grades-tab" class="tab-content hidden">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">My Grades</h5>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($grades_data)): ?>
                                <?php foreach ($grades_data as $semester): ?>
                                    <div class="card mb-4">
                                        <div class="card-header bg-light">
                                            <h6><?= htmlspecialchars($semester['semester_name']) ?> <?= htmlspecialchars($semester['academic_year']) ?></h6>
                                        </div>
                                        <div class="card-body">
                                            <?php foreach ($semester['quarters'] as $quarter): ?>
                                                <h6 class="mt-3 mb-3"><?= htmlspecialchars($quarter['quarter_name']) ?></h6>
                                                
                                                <?php if (!empty($quarter['grades'])): ?>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-hover">
                                                            <thead>
                                                                <tr>
                                                                    <th>Subject</th>
                                                                    <th>Grade</th>
                                                                    <th>Remarks</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php foreach ($quarter['grades'] as $grade): ?>
                                                                    <?php
                                                                    $remarks_class = ($grade['remarks'] == 'Passed') ? 'badge badge-success' : 'badge badge-danger';
                                                                    ?>
                                                                    <tr>
                                                                        <td><?= htmlspecialchars($grade['subject_name']) ?></td>
                                                                        <td><?= htmlspecialchars($grade['grade']) ?></td>
                                                                        <td><span class="<?= $remarks_class ?>"><?= htmlspecialchars($grade['remarks']) ?></span></td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                <?php else: ?>
                                                    <p class="text-muted">No grades recorded for this quarter.</p>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-muted">No semester/quarter data found.</p>
                            <?php endif; ?>
                        </div>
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
        });

        // Tab functionality
        function showTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.add('hidden');
            });
            
            // Remove active class from all tabs
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab and set active class
            document.getElementById(tabName + '-tab').classList.remove('hidden');
            event.target.classList.add('active');
        }

        // Toggle enrolled list
        function toggleEnrolledList() {
            const enrolledList = document.getElementById('enrolledList');
            enrolledList.classList.toggle('hidden');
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