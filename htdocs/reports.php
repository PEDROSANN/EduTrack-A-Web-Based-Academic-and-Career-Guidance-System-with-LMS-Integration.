<?php
session_start();
require 'db_connect.php';

// Check if user is logged in and is a teacher
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'teacher') {
    header("Location: index.php");
    exit();
}

$teacher_id = $_SESSION['account_id'];
$teacher_name = $_SESSION['fullname'] ?? 'Teacher';

// Optional filters from GET
$semester_id = isset($_GET['semester_id']) ? intval($_GET['semester_id']) : null;
$quarter_id  = isset($_GET['quarter_id']) ? intval($_GET['quarter_id']) : null;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 20; // Number of students to show

// Function to get PH grading remarks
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

// SQL: Fetch students with the lowest grades for this teacher
$sql = "
SELECT 
    s.student_id,
    a.first_name,
    a.last_name,
    subj.subject_name,
    -- Get the latest Q1 grade
    (SELECT g1.grade FROM tbl_grades g1 
     WHERE g1.student_id = s.student_id AND g1.subject_id = subj.subject_id 
     AND g1.grading_period = 'Q1' ORDER BY g1.date_recorded DESC LIMIT 1) as q1,
    
    -- Get the latest Q2 grade
    (SELECT g2.grade FROM tbl_grades g2 
     WHERE g2.student_id = s.student_id AND g2.subject_id = subj.subject_id 
     AND g2.grading_period = 'Q2' ORDER BY g2.date_recorded DESC LIMIT 1) as q2,
    
    -- Get the latest Q3 grade
    (SELECT g3.grade FROM tbl_grades g3 
     WHERE g3.student_id = s.student_id AND g3.subject_id = subj.subject_id 
     AND g3.grading_period = 'Q3' ORDER BY g3.date_recorded DESC LIMIT 1) as q3,
    
    -- Get the latest Q4 grade
    (SELECT g4.grade FROM tbl_grades g4 
     WHERE g4.student_id = s.student_id AND g4.subject_id = subj.subject_id 
     AND g4.grading_period = 'Q4' ORDER BY g4.date_recorded DESC LIMIT 1) as q4,
    
    g_final.grade as final_grade, 
    g_final.remarks,
    sec.section_name,
    yl.level_name
FROM tbl_grades g_final
JOIN tbl_students s ON g_final.student_id = s.student_id
JOIN tbl_accounts a ON s.account_id = a.account_id
JOIN tbl_subjects subj ON g_final.subject_id = subj.subject_id
JOIN tbl_teacher_assignments ta ON ta.subject_id = g_final.subject_id AND ta.section_id = s.section_id
JOIN tbl_sections sec ON s.section_id = sec.section_id
JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
WHERE ta.teacher_account_id = ? 
AND g_final.grading_period = 'Final'
";

// Add optional filters
if ($semester_id) {
    $sql .= " AND subj.semester_id = ? ";
}
if ($quarter_id) {
    $sql .= " AND g_final.quarter_id = ? ";
}

$sql .= " ORDER BY g_final.grade ASC, yl.level_name, sec.section_name, a.last_name, a.first_name LIMIT ?";

// Prepare statement
$stmt = $conn->prepare($sql);

// Bind parameters dynamically
$params = [$teacher_id];
$types = "i";

if ($semester_id) {
    $params[] = $semester_id;
    $types .= "i";
}
if ($quarter_id) {
    $params[] = $quarter_id;
    $types .= "i";
}

$params[] = $limit;
$types .= "i";

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

// Fetch assigned classes for sidebar
$assigned_classes = [];
$class_stmt = $conn->prepare("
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
$class_stmt->bind_param("i", $teacher_id);
$class_stmt->execute();
$class_res = $class_stmt->get_result();
if ($class_res) {
    while ($row = $class_res->fetch_assoc()) $assigned_classes[] = $row;
}
$class_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>EduTrack - Low Grades Report</title>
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

        .badge-primary {
            background: var(--secondary);
            color: white;
        }

        .badge-info {
            background: #17a2b8;
            color: white;
        }

        /* Form Styles */
        .filter-section {
            background: white;
            padding: 15px;
            border-radius: var(--radius);
            margin-bottom: 20px;
        }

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

        /* Alert Styles */
        .alert {
            border-radius: var(--radius);
            border: none;
        }

        .alert-info {
            background-color: #d1ecf1;
            border-color: #bee5eb;
            color: #0c5460;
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

        /* Subject Badge */
        .subject-badge {
            background: var(--accent);
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: .8rem;
            font-weight: 500;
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
            
            .filter-section {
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
                                <a href="?view_class=1&subject_id=<?= $class['subject_id'] ?>&section_id=<?= $class['section_id'] ?>">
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
                <li><a href="reports.php" class="active"><i class="fas fa-chart-bar"></i> Reports</a></li>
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
                            <h1>Low Grades Report</h1>
                            <p>View students with the lowest final grades in your classes.</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon blue">
                            <i class="fas fa-filter"></i>
                        </div>
                        <div>
                            <div class="card-title">Filter Results</div>
                            <div class="card-subtitle">Customize your low grades report</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Results Limit</label>
                                <select name="limit" class="form-select">
                                    <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>Top 10 Lowest</option>
                                    <option value="20" <?= $limit == 20 ? 'selected' : '' ?>>Top 20 Lowest</option>
                                    <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>Top 50 Lowest</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Semester</label>
                                <select name="semester_id" class="form-select">
                                    <option value="">All Semesters</option>
                                    <!-- You would populate this from your database -->
                                    <option value="1" <?= $semester_id == 1 ? 'selected' : '' ?>>1st Semester</option>
                                    <option value="2" <?= $semester_id == 2 ? 'selected' : '' ?>>2nd Semester</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Quarter</label>
                                <select name="quarter_id" class="form-select">
                                    <option value="">All Quarters</option>
                                    <!-- You would populate this from your database -->
                                    <option value="1" <?= $quarter_id == 1 ? 'selected' : '' ?>>1st Quarter</option>
                                    <option value="2" <?= $quarter_id == 2 ? 'selected' : '' ?>>2nd Quarter</option>
                                    <option value="3" <?= $quarter_id == 3 ? 'selected' : '' ?>>3rd Quarter</option>
                                    <option value="4" <?= $quarter_id == 4 ? 'selected' : '' ?>>4th Quarter</option>
                                </select>
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-check me-1"></i> Apply Filters
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Philippine Grading Scale Info -->
                <div class="card mb-4">
                    <div class="card-header">
                        <div class="card-icon cyan">
                            <i class="fas fa-info-circle"></i>
                        </div>
                        <div>
                            <div class="card-title">Philippine Grading Scale</div>
                            <div class="card-subtitle">Understanding grade ranges and remarks</div>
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

                <!-- Low Grades Report -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon purple">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div>
                            <div class="card-title">Students with Lowest Grades</div>
                            <div class="card-subtitle">
                                <?php if($limit): ?>
                                    Top <?= $limit ?> Lowest Grades
                                <?php endif; ?>
                                <span class="subject-badge ms-2"><?= $result->num_rows ?> Students</span>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if($result->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Student Name</th>
                                            <th>Year Level</th>
                                            <th>Section</th>
                                            <th>Subject</th>
                                            <th>Q1</th>
                                            <th>Q2</th>
                                            <th>Q3</th>
                                            <th>Q4</th>
                                            <th>Final Grade</th>
                                            <th>Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                       <?php while($row = $result->fetch_assoc()): 
    // Use final_grade instead of grade for remarks calculation
    $final_grade = $row['final_grade'];
    $remarks = $row['remarks'] ?: get_ph_remarks($final_grade);
    $remarks_class = get_ph_remarks_class($remarks);
?>
    <tr>
        <td>
            <strong><?= htmlspecialchars($row['last_name']) ?>, <?= htmlspecialchars($row['first_name']) ?></strong>
        </td>
        <td><?= htmlspecialchars($row['level_name']) ?></td>
        <td><?= htmlspecialchars($row['section_name']) ?></td>
        <td><?= htmlspecialchars($row['subject_name']) ?></td>
        
        <!-- Quarterly Grades -->
        <?php foreach (['q1', 'q2', 'q3', 'q4'] as $quarter): ?>
            <td class="text-center">
                <?php if ($row[$quarter]): ?>
                    <span class="badge <?= get_ph_remarks_class(get_ph_remarks($row[$quarter])) ?>">
                        <?= number_format($row[$quarter], 1) ?>
                    </span>
                <?php else: ?>
                    <span class="text-muted">-</span>
                <?php endif; ?>
            </td>
        <?php endforeach; ?>
        
        <!-- Final Grade - CHANGED FROM grade TO final_grade -->
        <td class="text-center">
            <span class="badge <?= $remarks_class ?>">
                <?= number_format($row['final_grade'], 1) ?>
            </span>
        </td>
        
        <!-- Remarks -->
        <td class="text-center">
            <span class="badge <?= $remarks_class ?>">
                <?= $remarks ?>
            </span>
        </td>
    </tr>
<?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                No students with low grades found for the selected filters.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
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

            // Submenu toggle
            document.querySelectorAll('.has-submenu > a').forEach(a => {
                a.addEventListener('click', e => {
                    e.preventDefault();
                    a.parentElement.classList.toggle('open');
                });
            });
        });
    </script>

</body>
</html>
<?php 
$stmt->close();
$conn->close(); 
?>