<?php
session_start();
require 'db_connect.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Allow both students and admins to access
if (!isset($_SESSION['account_id']) || ($_SESSION['role'] !== 'student' && $_SESSION['role'] !== 'admin')) {
    header("Location: index.php");
    exit();
}

$account_id = $_SESSION['account_id'];
$role       = $_SESSION['role'];
$fullname   = $_SESSION['fullname'];

// Strand definitions
$strands = [
    "STEM" => 0,
    "ABM" => 0,
    "HUMSS" => 0,
    "TVL" => 0
];

// Validated questions based on RIASEC career theory and DepEd guidelines - ALL 10 QUESTIONS
$questions = [
    "Your preferred learning style is:" => [
        "Hands-on experimentation and labs" => "STEM",
        "Case studies and financial simulations" => "ABM",
        "Group discussions and debates" => "HUMSS",
        "Practical demonstrations and workshops" => "TVL"
    ],
    "In group projects, you typically:" => [
        "Design technical solutions" => "STEM",
        "Manage budgets and resources" => "ABM",
        "Facilitate discussions and mediate" => "HUMSS",
        "Build/prototype physical components" => "TVL"
    ],
    "Your ideal work environment:" => [
        "Research lab or engineering firm" => "STEM",
        "Corporate office or bank" => "ABM",
        "Community center or media agency" => "HUMSS",
        "Workshop or industrial site" => "TVL"
    ],
    "Which task excites you most?" => [
        "Solving complex equations" => "STEM",
        "Developing business strategies" => "ABM",
        "Analyzing social issues" => "HUMSS",
        "Repairing mechanical systems" => "TVL"
    ],
    "Your strongest skill set:" => [
        "Quantitative analysis" => "STEM",
        "Financial planning" => "ABM",
        "Verbal communication" => "HUMSS",
        "Technical craftsmanship" => "TVL"
    ],
    // NEW QUESTIONS ADDED BELOW
    "When facing a problem, you usually:" => [
        "Analyze data and find logical solutions" => "STEM",
        "Consider cost-benefit and practical implications" => "ABM",
        "Discuss with others to understand perspectives" => "HUMSS",
        "Try hands-on approaches to fix it" => "TVL"
    ],
    "Your favorite type of project would be:" => [
        "Science fair experiment or coding challenge" => "STEM",
        "Business plan development" => "ABM",
        "Social awareness campaign" => "HUMSS",
        "Building functional equipment or products" => "TVL"
    ],
    "In your free time, you prefer to:" => [
        "Read science magazines or solve puzzles" => "STEM",
        "Follow stock markets or business news" => "ABM",
        "Join community activities or book clubs" => "HUMSS",
        "Fix gadgets or build things" => "TVL"
    ],
    "Your dream career involves:" => [
        "Innovating technology or scientific discovery" => "STEM",
        "Leading a successful company" => "ABM",
        "Making positive social change" => "HUMSS",
        "Mastering a technical trade" => "TVL"
    ],
    "What describes your personality best?" => [
        "Analytical and inquisitive" => "STEM",
        "Strategic and results-oriented" => "ABM",
        "Empathetic and communicative" => "HUMSS",
        "Practical and hands-on" => "TVL"
    ]
];

// CHED-aligned college programs (Philippine-specific)
$courses = [
    "STEM" => ["Computer Engineering", "Medical Technology", "Aeronautical Engineering", "Pharmacy", "Applied Physics"],
    "ABM" => ["Accountancy", "Financial Management", "Business Economics", "Banking and Finance", "Real Estate Management"],
    "HUMSS" => ["Journalism", "Community Development", "International Studies", "Filipino", "Anthropology"],
    "TVL" => ["Industrial Technology", "Food Technology", "Electronics Engineering", "Furniture Design", "Tourism Management"]
];

$strand_descriptions = [
    "STEM" => "Focuses on advanced sciences, technology, and mathematical applications",
    "ABM" => "Prepares for careers in business management, entrepreneurship, and accountancy",
    "HUMSS" => "Develops critical thinking for social sciences, humanities, and communication fields",
    "TVL" => "Provides technical-vocational proficiency for industry-ready skills"
];

// Initialize variables
$top_strand = "";
$form_submitted = false;
$previous_results = [];
$has_previous_result = false;
$all_questions_answered = true;
$save_success = false;

// Get previous results for students
if ($role === 'student') {
    $stmt = $conn->prepare("
        SELECT r.recommended_track, r.date_taken, r.result_text 
        FROM tbl_career_results r 
        INNER JOIN tbl_students s ON r.student_id = s.student_id 
        WHERE s.account_id = ? 
        ORDER BY r.date_taken DESC
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $account_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $has_previous_result = true;
            while ($row = $result->fetch_assoc()) {
                $previous_results[] = $row;
            }
        }
        $stmt->close();
    }
}

// Process form submission for ALL users (students take test, admins view results)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_assessment'])) {
    $form_submitted = true;
    
    // Check if all questions are answered
    foreach ($questions as $question => $options) {
        $question_key = md5($question);
        if (!isset($_POST[$question_key])) {
            $all_questions_answered = false;
            break;
        }
    }
    
    if ($all_questions_answered) {
        // Process each question's answer
        foreach ($questions as $question => $options) {
            $question_key = md5($question);
            if (isset($_POST[$question_key])) {
                $selected_answer = $_POST[$question_key];
                if (isset($strands[$selected_answer])) {
                    $strands[$selected_answer]++;
                }
            }
        }

        arsort($strands);
        
        // Get the first key (top strand)
        $top_strand = '';
        foreach ($strands as $strand => $score) {
            $top_strand = $strand;
            break;
        }
        
        // Save results to database for students only
        if ($role === 'student') {
            $student_id = null;
            $stmt = $conn->prepare("SELECT student_id FROM tbl_students WHERE account_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $account_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    $student_id = $row['student_id'];
                    
                    // Prepare result text
                    $result_text = "Recommended strand: $top_strand. " . $strand_descriptions[$top_strand];
                    
                    // Get or create test ID - FIXED: using 'description' instead of 'test_description'
                    $test_id = null;
                    $test_check = $conn->query("SELECT test_id FROM tbl_career_tests LIMIT 1");
                    if ($test_check && $test_check->num_rows > 0) {
                        $test_row = $test_check->fetch_assoc();
                        $test_id = $test_row['test_id'];
                    } else {
                        $insert_test = $conn->prepare("INSERT INTO tbl_career_tests (test_name, description) VALUES (?, ?)");
                        $test_name = "Career Path Assessment";
                        $test_desc = "Assessment to determine suitable SHS strand";
                        $insert_test->bind_param("ss", $test_name, $test_desc);
                        if ($insert_test->execute()) {
                            $test_id = $conn->insert_id;
                        }
                        $insert_test->close();
                    }
                    $test_check->close();
                    
                    // Check if student already has a result
                    $check_stmt = $conn->prepare("SELECT result_id FROM tbl_career_results WHERE student_id = ?");
                    if ($check_stmt) {
                        $check_stmt->bind_param("i", $student_id);
                        $check_stmt->execute();
                        $check_result = $check_stmt->get_result();
                        
                        if ($check_result->num_rows > 0) {
                            // Update existing result
                            $update_stmt = $conn->prepare("UPDATE tbl_career_results SET result_text = ?, recommended_track = ?, date_taken = NOW() WHERE student_id = ?");
                            if ($update_stmt) {
                                $update_stmt->bind_param("ssi", $result_text, $top_strand, $student_id);
                                if ($update_stmt->execute()) {
                                    $save_success = true;
                                }
                                $update_stmt->close();
                            }
                        } else {
                            // Insert new result
                            if ($test_id) {
                                $insert_stmt = $conn->prepare("INSERT INTO tbl_career_results (student_id, test_id, result_text, recommended_track) VALUES (?, ?, ?, ?)");
                                if ($insert_stmt) {
                                    $insert_stmt->bind_param("iiss", $student_id, $test_id, $result_text, $top_strand);
                                    if ($insert_stmt->execute()) {
                                        $save_success = true;
                                    }
                                    $insert_stmt->close();
                                }
                            }
                        }
                        
                        $check_stmt->close();
                        
                        // Refresh previous results
                        $refresh_stmt = $conn->prepare("SELECT recommended_track, date_taken, result_text FROM tbl_career_results WHERE student_id = ? ORDER BY date_taken DESC");
                        if ($refresh_stmt) {
                            $refresh_stmt->bind_param("i", $student_id);
                            $refresh_stmt->execute();
                            $refresh_result = $refresh_stmt->get_result();
                            $previous_results = [];
                            while ($row = $refresh_result->fetch_assoc()) {
                                $previous_results[] = $row;
                            }
                            $has_previous_result = true;
                            $refresh_stmt->close();
                        }
                    }
                }
                $stmt->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Career Path Assessment</title>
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

        /* Question Card */
        .question-card {
            margin-bottom: 20px;
            border-left: 4px solid var(--secondary);
        }

        .result-card {
            border-left: 4px solid var(--accent);
        }

        /* Strand Badge */
        .strand-badge {
            font-size: 1.2rem;
            padding: 8px 15px;
            margin-bottom: 15px;
            border-radius: 6px;
            font-weight: 600;
            text-align: center;
        }

        .stem-badge {
            background-color: #e3f2fd;
            color: #1565c0;
            border: 2px solid #1565c0;
        }

        .abm-badge {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #2e7d32;
        }

        .humss-badge {
            background-color: #f3e5f5;
            color: #7b1fa2;
            border: 2px solid #7b1fa2;
        }

        .tvl-badge {
            background-color: #fff3e0;
            color: #e65100;
            border: 2px solid #e65100;
        }

        .course-item {
            padding: 8px 15px;
            margin-bottom: 5px;
            background-color: #f5f5f5;
            border-radius: 4px;
            border-left: 3px solid var(--accent);
        }

        .history-item {
            border-left: 4px solid var(--secondary);
            padding: 15px;
            margin-bottom: 10px;
            background: #f8f9fa;
            border-radius: 5px;
        }

        /* Error Message */
        .error-message {
            background: #ffe5e5;
            color: #d9534f;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #d9534f;
        }

        /* Form Elements */
        .form-check-input:checked {
            background-color: var(--accent);
            border-color: var(--accent);
        }

        .form-check-label {
            padding-left: 10px;
            cursor: pointer;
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

        .premium-badge {
            background: linear-gradient(45deg, #FFD700, #FFA500);
            color: #000;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }

        /* White logout button */
        .logout-btn {
            color: rgba(255,255,255,0.8) !important;
        }

        .logout-btn:hover {
            color: white !important;
            background-color: rgba(0,0,0,0.2) !important;
        }

        .score-bar {
            height: 8px;
            border-radius: 4px;
            margin: 5px 0;
            background: linear-gradient(90deg, var(--accent), var(--secondary));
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
            }
            
            .card-icon {
                margin-right: 0;
                margin-bottom: 10px;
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
                <div class="user-avatar"><?= substr($fullname, 0, 1) ?></div>
                <div class="user-name"><?= htmlspecialchars(explode(" ", $fullname)[0]) ?></div>
            </div>
        </header>

        <!-- Mobile Overlay -->
        <div class="mobile-overlay" id="mobileOverlay"></div>

        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <h4><i class="fas fa-graduation-cap"></i> EduTrack</h4>
                <p class="mb-0"><?= ucfirst($role) ?> Portal</p>
            </div>
            
            <?php if ($role === 'admin'): ?>
            <!-- Admin Sidebar with Submenus -->
            <ul class="sidebar-menu">
                <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>

                <li class="has-submenu">
                    <a href="#"><i class="fas fa-users-cog"></i><span>Manage Users</span></a>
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
                    <a href="#"><i class="fas fa-book-open"></i><span>Academics</span></a>
                    <ul class="submenu">
                        <li><a href="year_levels.php">Year Levels</a></li>
                        <li><a href="manage_sections.php">Sections</a></li>
                        <li><a href="admin_subjects_manage.php">Student Subjects</a></li>
                        <li><a href="subject_adding.php">Add Subjects</a></li>
                        <li><a href="careerpath.php" class="active">Career Result</a></li>
                    </ul>
                </li>

                <li class="has-submenu">
                    <a href="#"><i class="fas fa-cogs"></i><span>System</span></a>
                    <ul class="submenu">
                        <li><a href="feedbacks.php">View Feedbacks</a></li>
                        <li><a href="archive_manager.php">Archive Manager</a></li>
                        <li><a href="change_pass.php">Settings</a></li>
                    </ul>
                </li>

                <li><a href="logout.php" class="logout-btn" onclick="return confirmLogout()"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a></li>
            </ul>
            
            <?php else: ?>
            <!-- Student Sidebar -->
            <ul class="sidebar-menu">
                <li><a href="student_dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="grades_view.php"><i class="fas fa-chart-bar"></i> Grades</a></li>
                <li><a href="student_activities.php"><i class="fas fa-tasks"></i> Activities</a></li>
                <li><a href="student_records.php"><i class="fas fa-chart-line"></i> Records</a></li>
                <li><a href="careerpath.php"><i class="fas fa-clipboard-check"></i> Career Test</a></li>
                <li><a href="feedbacks.php"><i class="fas fa-comment-dots"></i> Feedback</a></li>
                <li><a href="index.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>   
            </ul>
            <?php endif; ?>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="content-area" id="contentArea">
                <?php if ($role === 'admin'): ?>
                    <!-- Admin View: Show all results -->
                    <div class="welcome-banner">
                        <div class="welcome-content">
                            <div class="welcome-text">
                                <h1>Career Test Results</h1>
                                <p>View all student career assessment results and recommendations</p>
                            </div>
                            <div class="welcome-icon">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon blue">
                                <i class="fas fa-users"></i>
                            </div>
                            <div>
                                <div class="card-title">Student Career Results</div>
                                <div class="card-subtitle">All career assessment submissions</div>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php
                            // FIXED: Using correct column names from your database
                            $sql = "
                                SELECT r.result_id, r.result_text, r.recommended_track, r.date_taken,
                                       s.student_id, a.first_name, a.last_name
                                FROM tbl_career_results r
                                INNER JOIN tbl_students s ON r.student_id = s.student_id
                                INNER JOIN tbl_accounts a ON s.account_id = a.account_id
                                ORDER BY r.date_taken DESC
                            ";
                            $result = $conn->query($sql);

                            if ($result && $result->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Student Name</th>
                                                <th>Recommended Strand</th>
                                                <th>Result Details</th>
                                                <th>Date Taken</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($row = $result->fetch_assoc()):
                                                $studentName = htmlspecialchars($row['first_name'] . " " . $row['last_name']);
                                                $resultText  = htmlspecialchars($row['result_text']);
                                                $track       = htmlspecialchars($row['recommended_track']);
                                                $date        = htmlspecialchars($row['date_taken']);
                                            ?>
                                                <tr>
                                                    <td><?= $studentName ?></td>
                                                    <td>
                                                        <span class="badge 
                                                            <?= strtolower($track) == 'stem' ? 'badge-success' : '' ?>
                                                            <?= strtolower($track) == 'abm' ? 'badge-warning' : '' ?>
                                                            <?= strtolower($track) == 'humss' ? 'badge-danger' : '' ?>
                                                            <?= strtolower($track) == 'tvl' ? 'badge-primary' : '' ?>">
                                                            <?= $track ?>
                                                        </span>
                                                    </td>
                                                    <td><?= $resultText ?></td>
                                                    <td><?= $date ?></td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-center text-muted">No career assessment results found.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                
                <?php elseif ($form_submitted && !$all_questions_answered): ?>
                    <!-- Error Message for Incomplete Form -->
                    <div class="welcome-banner">
                        <div class="welcome-content">
                            <div class="welcome-text">
                                <h1>Career Assessment</h1>
                                <p>Complete the assessment to discover your ideal career path</p>
                            </div>
                            <div class="welcome-icon">
                                <i class="fas fa-clipboard-check"></i>
                            </div>
                        </div>
                    </div>

                    <div class="error-message">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Please answer all questions before submitting.</strong>
                    </div>
                    
                    <!-- Show the form again with previous selections -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon blue">
                                <i class="fas fa-question-circle"></i>
                            </div>
                            <div>
                                <div class="card-title">Career Path Assessment</div>
                                <div class="card-subtitle">Answer all questions to get your results</div>
                            </div>
                        </div>
                        <div class="card-body">
                            <form method="POST" class="mt-4">
                                <?php $question_num = 1; ?>
                                <?php foreach ($questions as $question => $options): ?>
                                    <div class="card question-card mb-3">
                                        <div class="card-body">
                                            <h5 class="card-title">
                                                <span class="badge badge-primary me-2"><?= $question_num ?></span>
                                                <?= $question ?>
                                            </h5>
                                            <div class="form-group">
                                                <?php foreach ($options as $option => $strand): ?>
                                                    <div class="form-check mb-2">
                                                        <input class="form-check-input" type="radio" 
                                                               name="<?= md5($question) ?>" 
                                                               id="<?= md5($question.$option) ?>" 
                                                               value="<?= $strand ?>"
                                                               <?= (isset($_POST[md5($question)]) && $_POST[md5($question)] == $strand) ? 'checked' : '' ?>>
                                                        <label class="form-check-label" for="<?= md5($question.$option) ?>">
                                                            <?= $option ?>
                                                        </label>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php $question_num++; ?>
                                <?php endforeach; ?>
                                
                                <div class="d-grid gap-2">
                                    <button type="submit" name="submit_assessment" class="btn btn-primary btn-lg">
                                        <i class="fas fa-paper-plane me-2"></i>Submit & Save Results
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                
                <?php elseif ($form_submitted && $all_questions_answered): ?>
                    <!-- Student Results Display -->
                    <div class="welcome-banner">
                        <div class="welcome-content">
                            <div class="welcome-text">
                                <h1>Assessment Results</h1>
                                <p>Your career path recommendation is ready!</p>
                            </div>
                            <div class="welcome-icon">
                                <i class="fas fa-award"></i>
                            </div>
                        </div>
                    </div>

                    <div class="card result-card">
                        <div class="card-header">
                            <div class="card-icon blue">
                                <i class="fas fa-clipboard-check"></i>
                            </div>
                            <div>
                                <div class="card-title">Your Career Assessment Results</div>
                                <div class="card-subtitle">Based on your interests and skills</div>
                            </div>
                            <?php if ($save_success): ?>
                                <span class="premium-badge ms-auto"><i class="fas fa-save me-1"></i>Results Saved</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php 
                            $badge_class = strtolower($top_strand) . '-badge';
                            echo "<div class='strand-badge $badge_class'><i class='fas fa-award me-2'></i>Recommended Strand: $top_strand</div>";
                            echo "<p class='lead'>{$strand_descriptions[$top_strand]}</p>";
                            ?>
                            
                            <h5 class="mt-4"><i class="fas fa-graduation-cap me-2"></i>Suggested College Programs:</h5>
                            <div class="row mt-3">
                                <?php foreach ($courses[$top_strand] as $course): ?>
                                    <div class="col-md-6 mb-2">
                                        <div class="course-item">
                                            <i class="fas fa-book me-2"></i><?= $course ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="mt-4">
                                <h5><i class="fas fa-chart-bar me-2"></i>Your Strand Scores:</h5>
                                <div class="table-responsive mt-3">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Strand</th>
                                                <th>Score</th>
                                                <th>Percentage</th>
                                                <th>Visual</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            $total = array_sum($strands);
                                            foreach ($strands as $strand => $score): 
                                                $percentage = ($total > 0) ? round(($score / $total) * 100) : 0;
                                                $is_top = ($strand == $top_strand);
                                            ?>
                                                <tr class="<?= $is_top ? 'table-success' : '' ?>">
                                                    <td>
                                                        <strong><?= $strand ?></strong>
                                                        <?php if ($is_top): ?>
                                                            <span class="badge badge-success ms-2">Top Match</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= $score ?>/<?= $total ?></td>
                                                    <td><?= $percentage ?>%</td>
                                                    <td style="width: 30%">
                                                        <div class="score-bar" style="width: <?= $percentage ?>%"></div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            
                            <?php if ($save_success): ?>
                                <div class="alert alert-success mt-4">
                                    <h6><i class="fas fa-save me-2"></i>Results Successfully Saved!</h6>
                                    <p class="mb-0">Your assessment results have been saved to your account. You can view your test history anytime.</p>
                                </div>
                            <?php endif; ?>
                            
                            <div class="d-grid gap-2 d-md-flex justify-content-md-start mt-4">
                                <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-primary">
                                    <i class="fas fa-redo me-2"></i>Retake Assessment
                                </a>
                                <a href="student_dashboard.php" class="btn btn-outline-primary ms-2">
                                    <i class="fas fa-tachometer-alt me-2"></i>Back to Dashboard
                                </a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Student Assessment Form -->
                    <div class="welcome-banner">
                        <div class="welcome-content">
                            <div class="welcome-text">
                                <h1>Career Path Assessment</h1>
                                <p>Discover your ideal Senior High School strand and future career path</p>
                            </div>
                            <div class="welcome-icon">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon blue">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                            <div>
                                <div class="card-title">Career Path Assessment</div>
                                <div class="card-subtitle">Answer honestly for accurate results</div>
                            </div>
                            
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info">
                                <h5><i class="fas fa-user-check me-2"></i>Welcome, <?= htmlspecialchars($fullname) ?>!</h5>
                                <p class="mb-0">Your results will be automatically saved to your account. You can track your progress over time.</p>
                            </div>
                            
                            <!-- Previous Results -->
                            <?php if ($has_previous_result): ?>
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Your Previous Results</h5>
                                    </div>
                                    <div class="card-body">
                                        <?php foreach ($previous_results as $index => $result): ?>
                                            <div class="history-item">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <h6 class="mb-1">
                                                        <span class="badge badge-primary me-2"><?= $index + 1 ?></span>
                                                        <?= $result['recommended_track'] ?>
                                                    </h6>
                                                    <small class="text-muted"><?= date('M j, Y g:i A', strtotime($result['date_taken'])) ?></small>
                                                </div>
                                                <p class="mb-0 text-muted"><?= $result['result_text'] ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <p class="lead">This assessment will help determine the most suitable Senior High School strand for you based on your interests and skills.</p>
                            <p>Answer all 10 questions honestly to get accurate results.</p>
                            
                            <form method="POST" class="mt-4">
                                <?php $question_num = 1; ?>
                                <?php foreach ($questions as $question => $options): ?>
                                    <div class="card question-card mb-3">
                                        <div class="card-body">
                                            <h5 class="card-title">
                                                <span class="badge badge-primary me-2"><?= $question_num ?></span>
                                                <?= $question ?>
                                            </h5>
                                            <div class="form-group">
                                                <?php foreach ($options as $option => $strand): ?>
                                                    <div class="form-check mb-2">
                                                        <input class="form-check-input" type="radio" 
                                                               name="<?= md5($question) ?>" 
                                                               id="<?= md5($question.$option) ?>" 
                                                               value="<?= $strand ?>" required>
                                                        <label class="form-check-label" for="<?= md5($question.$option) ?>">
                                                            <?= $option ?>
                                                        </label>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php $question_num++; ?>
                                <?php endforeach; ?>
                                
                                <div class="d-grid gap-2">
                                    <button type="submit" name="submit_assessment" class="btn btn-primary btn-lg">
                                        <i class="fas fa-paper-plane me-2"></i>Submit & Save Results
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced session management script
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
                    // Clear client-side storage
                    localStorage.clear();
                    sessionStorage.clear();
                    return true;
                }
                return false;
            }

            // Set up logout link handler
            const logoutLinks = document.querySelectorAll('a[href="logout.php"]');
            logoutLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    if (!confirmLogout()) {
                        e.preventDefault();
                    }
                });
            });

            // Manage browser history for better navigation
            if (window.history && window.history.pushState) {
                // Add a new history entry
                window.history.pushState(null, null, window.location.href);
                
                // Handle back/forward navigation
                window.addEventListener('popstate', function() {
                    // Check if we should reload (optional)
                    if (performance.navigation.type === 2) {
                        window.location.reload();
                    }
                });
            }

            // Toggle submenu functionality
            document.querySelectorAll(".has-submenu > a").forEach(link => {
                link.addEventListener("click", e => {
                    e.preventDefault();
                    link.parentElement.classList.toggle("open");
                });
            });
        });

        // Handle page visibility changes
        window.onpageshow = function(event) {
            if (event.persisted) {
                // Page was loaded from cache (like when using back button)
                window.location.reload();
            }
        };
    </script>
</body>
</html>
<?php $conn->close(); ?>