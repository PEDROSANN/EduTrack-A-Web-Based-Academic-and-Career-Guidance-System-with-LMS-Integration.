<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

require 'db_connect.php';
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
// Ensure only logged-in admins can access
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Fetch all year levels for dropdown
$year_levels = $conn->query("
    SELECT year_level_id, level_name, education_stage 
    FROM tbl_yearlevels 
    ORDER BY year_level_id
")->fetch_all(MYSQLI_ASSOC);

// Fetch all strands for filtering
$strands = $conn->query("
    SELECT strand_id, strand_name, strand_code 
    FROM tbl_strands 
    ORDER BY strand_name
")->fetch_all(MYSQLI_ASSOC);

// Get filter parameters
$selected_strand = $_GET['strand'] ?? '';
$selected_year_level = $_GET['year_level'] ?? '';

// Build query with filters
$where_conditions = [];
$params = [];
$types = '';

if ($selected_strand) {
    $where_conditions[] = "s.strand_id = ?";
    $params[] = $selected_strand;
    $types .= 'i';
}

if ($selected_year_level) {
    $where_conditions[] = "s.year_level_id = ?";
    $params[] = $selected_year_level;
    $types .= 'i';
}

$where_clause = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Fetch all subjects with year level and strand information
$subjects_query = "
    SELECT DISTINCT s.subject_id, s.subject_name, s.year_level_id, s.semester, s.strand_id,
           COALESCE(yl.level_name, 'Ungrouped') as level_name, 
           COALESCE(yl.education_stage, 'Ungrouped') as education_stage,
           COALESCE(str.strand_name, 'General') as strand_name,
           COALESCE(str.strand_code, 'GEN') as strand_code
    FROM tbl_subjects s
    LEFT JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
    LEFT JOIN tbl_strands str ON s.strand_id = str.strand_id
    $where_clause
    ORDER BY yl.year_level_id, str.strand_name, s.subject_name
";

// Prepare and execute query with parameters if any
if ($params) {
    $stmt = $conn->prepare($subjects_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $subjects = $conn->query($subjects_query)->fetch_all(MYSQLI_ASSOC);
}

// Handle subject addition
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_subject'])) {
    $subject_name = trim($_POST['subject_name']);
    $year_level_id = $_POST['year_level_id'];
    $strand_id = !empty($_POST['strand_id']) ? $_POST['strand_id'] : null; // Get strand if provided
    
    // Set semester based on grade level
    $semester = 'Full Year'; // Default value
    if ($year_level_id == 11 || $year_level_id == 12) {
        $semester = $_POST['semester'] ?? 'Full Year';
    }
    
    // Validate input
    if (empty($subject_name)) {
        $_SESSION['error'] = "Subject name is required.";
    } else {
        // Check if subject already exists for this year level and strand
        if ($strand_id) {
            $check_stmt = $conn->prepare("SELECT * FROM tbl_subjects WHERE subject_name = ? AND year_level_id = ? AND strand_id = ?");
            $check_stmt->bind_param("sii", $subject_name, $year_level_id, $strand_id);
        } else {
            $check_stmt = $conn->prepare("SELECT * FROM tbl_subjects WHERE subject_name = ? AND year_level_id = ? AND (strand_id IS NULL OR strand_id = '')");
            $check_stmt->bind_param("si", $subject_name, $year_level_id);
        }
        $check_stmt->execute();
        
        if ($check_stmt->get_result()->num_rows > 0) {
            $_SESSION['error'] = "Subject '$subject_name' already exists for this year level" . ($strand_id ? " and strand" : "") . ".";
        } else {
            // Insert new subject with strand
            $insert_stmt = $conn->prepare("INSERT INTO tbl_subjects (subject_name, year_level_id, semester, strand_id) VALUES (?, ?, ?, ?)");
            $insert_stmt->bind_param("sisi", $subject_name, $year_level_id, $semester, $strand_id);
            
            if ($insert_stmt->execute()) {
                $strand_text = $strand_id ? " for strand" : "";
                $_SESSION['success'] = "Subject '$subject_name' added successfully$strand_text.";
                
                // Log the action
                $log_stmt = $conn->prepare("INSERT INTO tbl_audit_logs (account_id, action) VALUES (?, ?)");
                $log_action = "Added subject: $subject_name for year level ID $year_level_id" . ($strand_id ? " and strand ID $strand_id" : "");
                $log_stmt->bind_param("is", $_SESSION['account_id'], $log_action);
                $log_stmt->execute();
                $log_stmt->close();
                
                // Refresh the page to show updated list
                header("Location: subject_adding.php");
                exit();
            } else {
                $_SESSION['error'] = "Error adding subject: " . $conn->error;
            }
            $insert_stmt->close();
        }
        $check_stmt->close();
    }
}

// Handle subject deletion
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_subject'])) {
    $subject_id = $_POST['subject_id'];
    
    // Get subject name for confirmation message
    $subject_stmt = $conn->prepare("SELECT subject_name FROM tbl_subjects WHERE subject_id = ?");
    $subject_stmt->bind_param("i", $subject_id);
    $subject_stmt->execute();
    $subject_result = $subject_stmt->get_result();
    $subject_name = $subject_result->fetch_assoc()['subject_name'];
    $subject_stmt->close();
    
    // Delete subject
    $delete_stmt = $conn->prepare("DELETE FROM tbl_subjects WHERE subject_id = ?");
    $delete_stmt->bind_param("i", $subject_id);
    
    if ($delete_stmt->execute()) {
        $_SESSION['success'] = "Subject '$subject_name' deleted successfully.";
        
        // Log the action
        $log_stmt = $conn->prepare("INSERT INTO tbl_audit_logs (account_id, action) VALUES (?, ?)");
        $log_action = "Deleted subject ID $subject_id: $subject_name";
        $log_stmt->bind_param("is", $_SESSION['account_id'], $log_action);
        $log_stmt->execute();
        $log_stmt->close();
        
        // Refresh the page to show updated list
                header("Location: subject_adding.php");
        exit();
    } else {
        $_SESSION['error'] = "Error deleting subject: " . $conn->error;
    }
    $delete_stmt->close();
}

// Handle subject editing - FIXED VERSION
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_subject'])) {
    $subject_id = intval($_POST['subject_id']);
    $subject_name = trim($_POST['edit_subject_name']);
    
    // Get the current year_level_id and semester from the database
    $current_stmt = $conn->prepare("SELECT year_level_id, semester FROM tbl_subjects WHERE subject_id = ?");
    $current_stmt->bind_param("i", $subject_id);
    $current_stmt->execute();
    $current_result = $current_stmt->get_result();
    $current_data = $current_result->fetch_assoc();
    $year_level_id = $current_data['year_level_id'];
    $current_semester = $current_data['semester'];
    $current_stmt->close();

    // Set semester based on grade level
    $semester = $current_semester; // Keep the current semester by default
    if ($year_level_id == 11 || $year_level_id == 12) {
        $semester = $_POST['edit_semester'] ?? $current_semester;
    }

    // Validate input
    if (empty($subject_name)) {
        $_SESSION['error'] = "Subject name is required.";
    } else {
        // Check if subject already exists for this year level (excluding current subject)
        $check_stmt = $conn->prepare("SELECT * FROM tbl_subjects WHERE subject_name = ? AND year_level_id = ? AND subject_id != ?");
        $check_stmt->bind_param("sii", $subject_name, $year_level_id, $subject_id);
        $check_stmt->execute();

        if ($check_stmt->get_result()->num_rows > 0) {
            $_SESSION['error'] = "Subject '$subject_name' already exists for this year level.";
        } else {
            // Update subject
            $update_stmt = $conn->prepare("
                UPDATE tbl_subjects 
                SET subject_name = ?, semester = ? 
                WHERE subject_id = ?
            ");
            $update_stmt->bind_param("ssi", $subject_name, $semester, $subject_id);

            if ($update_stmt->execute()) {
                $_SESSION['success'] = "Subject '$subject_name' updated successfully.";

                // Log the action
                $log_stmt = $conn->prepare("INSERT INTO tbl_audit_logs (account_id, action) VALUES (?, ?)");
                $log_action = "Updated subject ID $subject_id: $subject_name";
                $log_stmt->bind_param("is", $_SESSION['account_id'], $log_action);
                $log_stmt->execute();
                $log_stmt->close();

                // Refresh the page to show updated list
                header("Location: subject_adding.php");
                exit();
            } else {
                $_SESSION['error'] = "Error updating subject: " . $update_stmt->error;
            }
            $update_stmt->close();
        }
        $check_stmt->close();
    }
}

// Function to group subjects by education stage, year level, and strand
function groupSubjectsByEducationStage($subjects) {
    $grouped = [];
    
    foreach ($subjects as $subject) {
        // Use null coalescing to provide default values if keys don't exist
        $education_stage = $subject['education_stage'] ?? 'Ungrouped';
        $year_level = $subject['level_name'] ?? 'General';
        $strand = $subject['strand_name'] ?? 'General';
        
        if (!isset($grouped[$education_stage])) {
            $grouped[$education_stage] = [];
        }
        
        if (!isset($grouped[$education_stage][$year_level])) {
            $grouped[$education_stage][$year_level] = [];
        }
        
        if (!isset($grouped[$education_stage][$year_level][$strand])) {
            $grouped[$education_stage][$year_level][$strand] = [];
        }
        
        $grouped[$education_stage][$year_level][$strand][] = $subject;
    }
    
    return $grouped;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="google" content="notranslate">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex">
    <meta http-equiv="Content-Language" content="en">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>EduTrack - Add Subjects by Grade</title>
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

        /* Hidden Class */
        .hidden {
            display: none;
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

        /* Education Stage Header */
        .education-stage-header {
            background-color: #e9ecef;
            padding: 10px 15px;
            margin-top: 20px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 1.2rem;
        }

        .year-level-header {
            background-color: #f8f9fa;
            padding: 8px 15px;
            margin-top: 15px;
            border-left: 4px solid var(--secondary);
            border-radius: 4px;
            font-weight: 600;
        }

        .semester-badge {
            font-size: 0.8rem;
            padding: 0.35em 0.65em;
        }

        .subject-card {
            transition: all 0.3s ease;
        }

        .subject-card:hover {
            background-color: #f8f9fa !important;
            transform: translateY(-2px);
        }

        .action-buttons {
            transition: opacity 0.3s ease;
        }

        .edit-mode .subject-card {
            background-color: #e8f5e9 !important;
        }

        .delete-mode .subject-card {
            background-color: #ffe6e6 !important;
        }

        .modal-content {
            border-radius: 10px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        /* Hide semester field by default */
        .semester-field {
            display: none;
        }

        /* Hide strand field by default */
        .strand-field {
            display: none;
        }

        /* Action buttons styling */
        .action-buttons {
            display: none;
        }

        .delete-mode .action-buttons,
        .edit-mode .action-buttons {
            display: flex !important;
        }

        /* Submenu styles */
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
                <li><a href="admin_dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>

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
                        <li><a href="admin_subjects_manage.php">Student Subjects</a></li>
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
                <!-- Welcome Banner -->
                <div class="welcome-banner">
                    <div class="welcome-content">
                        <div class="welcome-text">
                            <h1>Welcome, <?= htmlspecialchars(explode(" ", $adminName)[0]) ?>!</h1>
                            <p>Subject Management - Add and manage subjects by grade level</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-book"></i>
                        </div>
                    </div>
                </div>

                <!-- Success/Error Notification -->
                <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-notification alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?= $_SESSION['error'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-notification alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?= $_SESSION['success'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['success']); ?>
                <?php endif; ?>

                <!-- Add Subject Form -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon blue">
                            <i class="fas fa-plus"></i>
                        </div>
                        <div>
                            <h5 class="mb-0">Add New Subject</h5>
                            <p class="mb-0 text-muted">Create a new subject for a specific grade level</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label for="subject_name" class="form-label">Subject Name</label>
                                    <input type="text" class="form-control" id="subject_name" name="subject_name" required>
                                </div>
                                <div class="col-md-3">
                                    <label for="year_level_id" class="form-label">Grade Level</label>
                                    <select class="form-select" id="year_level_id" name="year_level_id" required onchange="toggleStrandField()">
                                        <option value="">-- Select Grade Level --</option>
                                        <?php foreach($year_levels as $level): ?>
                                            <option value="<?= $level['year_level_id'] ?>">
                                                <?= htmlspecialchars($level['level_name']) ?> (<?= $level['education_stage'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 strand-field">
                                    <label for="strand_id" class="form-label">Strand</label>
                                    <select class="form-select" id="strand_id" name="strand_id">
                                        <option value="">-- Select Strand --</option>
                                        <?php foreach($strands as $strand): ?>
                                            <option value="<?= $strand['strand_id'] ?>">
                                                <?= htmlspecialchars($strand['strand_name']) ?> (<?= $strand['strand_code'] ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 semester-field">
                                    <label for="semester" class="form-label">Semester</label>
                                    <select class="form-select" id="semester" name="semester">
                                        <option value="Full Year">Full Year</option>
                                        <option value="1">1st Semester</option>
                                        <option value="2">2nd Semester</option>
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" name="add_subject" class="btn btn-success w-100">
                                        <i class="fas fa-plus"></i> Add Subject
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Existing Subjects Card -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0">Existing Subjects</h5>
                            <p class="mb-0 text-muted">Organized by education stage, grade level, and strand</p>
                        </div>
                        <!-- Toggle buttons -->
                        <div>
                            <button id="toggleEdit" class="btn btn-sm btn-outline-primary me-2">
                                <i class="fas fa-edit"></i> Edit Mode
                            </button>
                            <button id="toggleDelete" class="btn btn-sm btn-outline-danger">
                                <i class="fas fa-trash"></i> Delete Mode
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($subjects)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i>
                                No subjects found. Add your first subject using the form above.
                            </div>
                        <?php else: ?>
                            <div class="accordion" id="subjectsAccordion">
                                <?php 
                                $grouped_subjects = groupSubjectsByEducationStage($subjects);
                                $stageIndex = 0;

                                foreach ($grouped_subjects as $education_stage => $year_levels): 
                                    $stageIndex++;
                                ?>
                                    <div class="accordion-item mb-2">
                                        <h2 class="accordion-header" id="heading<?= $stageIndex ?>">
                                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $stageIndex ?>">
                                                <strong><?= $education_stage ?> Subjects</strong>
                                            </button>
                                        </h2>
                                        <div id="collapse<?= $stageIndex ?>" class="accordion-collapse collapse" data-bs-parent="#subjectsAccordion">
                                            <div class="accordion-body">
                                                <?php foreach ($year_levels as $year_level => $strands): ?>
                                                    <h6 class="mt-3 text-primary"><?= $year_level ?></h6>
                                                    <?php foreach ($strands as $strand => $subjects_list): ?>
                                                        <?php if ($strand !== 'General'): ?>
                                                            <h6 class="mt-2 text-secondary">
                                                                <small><i class="fas fa-graduation-cap"></i> Strand: <?= $strand ?></small>
                                                            </h6>
                                                        <?php endif; ?>
                                                        <div class="row">
                                                            <?php foreach ($subjects_list as $subject): ?>
                                                                <div class="col-md-4 mb-2">
                                                                    <div class="subject-card border rounded p-2 bg-light d-flex justify-content-between align-items-center">
                                                                        <span>
                                                                            <i class="fas fa-book text-secondary"></i>
                                                                            <?= htmlspecialchars($subject['subject_name']) ?>
                                                                            <?php if ($subject['year_level_id'] == 11 || $subject['year_level_id'] == 12): ?>
                                                                            <span class="badge bg-info ms-1">
                                                                                <?= $subject['semester'] === '1' ? '1st Sem' : 
                                                                                    ($subject['semester'] === '2' ? '2nd Sem' : 'Full Year') ?>
                                                                            </span>
                                                                            <?php endif; ?>
                                                                            <?php if ($subject['strand_name'] !== 'General'): ?>
                                                                            <span class="badge bg-warning ms-1">
                                                                                <?= $subject['strand_code'] ?>
                                                                            </span>
                                                                            <?php endif; ?>
                                                                        </span>

                                                                        <!-- Action buttons -->
                                                                        <div class="action-buttons">
                                                                            <button type="button" class="btn btn-sm btn-primary me-1 edit-btn" 
                                                                                data-subject-id="<?= $subject['subject_id'] ?>"
                                                                                data-subject-name="<?= htmlspecialchars($subject['subject_name']) ?>"
                                                                                data-year-level="<?= $subject['year_level_id'] ?>"
                                                                                data-semester="<?= $subject['semester'] ?>">
                                                                                <i class="fas fa-edit"></i>
                                                                            </button>
                                                                            <form method="POST" class="d-inline">
                                                                                <input type="hidden" name="subject_id" value="<?= $subject['subject_id'] ?>">
                                                                                <button type="submit" name="delete_subject" class="btn btn-sm btn-danger"
                                                                                    onclick="return confirm('Are you sure you want to delete this subject? This action cannot be undone.')">
                                                                                    <i class="fas fa-trash"></i>
                                                                                </button>
                                                                            </form>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Subject Modal -->
    <div class="modal fade" id="editSubjectModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Subject</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="subject_id" id="edit_subject_id">
                        <div class="mb-3">
                            <label for="edit_subject_name" class="form-label">Subject Name</label>
                            <input type="text" class="form-control" id="edit_subject_name" name="edit_subject_name" required>
                        </div>
                        <div class="mb-3 semester-field" id="edit_semester_container">
                            <label for="edit_semester" class="form-label">Semester</label>
                            <select class="form-select" id="edit_semester" name="edit_semester">
                                <option value="Full Year">Full Year</option>
                                <option value="1">1st Semester</option>
                                <option value="2">2nd Semester</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="edit_subject" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Extension error handling - placed at the very beginning
    (function() {
        // Suppress extension-related errors
        const originalError = console.error;
        console.error = function() {
            const args = Array.from(arguments);
            const errorString = args.join(' ').toLowerCase();
            
            if (errorString.includes('message port closed') || 
                errorString.includes('translate-page') ||
                errorString.includes('content-all.js') ||
                errorString.includes('extension')) {
                return; // Suppress these errors
            }
            
            originalError.apply(console, args);
        };
        
        // Handle uncaught exceptions
        window.addEventListener('error', function(e) {
            const errorMsg = (e.message || '').toLowerCase();
            const errorFile = (e.filename || '').toLowerCase();
            
            if (errorMsg.includes('message port closed') || 
                errorMsg.includes('translate-page') ||
                errorFile.includes('content-all.js') ||
                errorFile.includes('extension') ||
                errorFile.includes('chrome-extension')) {
                e.stopImmediatePropagation();
                e.preventDefault();
                return false;
            }
        });
        
        // Handle unhandled promise rejections
        window.addEventListener('unhandledrejection', function(e) {
            const reason = (e.reason || '').toString().toLowerCase();
            
            if (reason.includes('message port closed') || 
                reason.includes('translate-page')) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            }
        });
        
        // Prevent Chrome extension interference
        if (typeof chrome !== 'undefined' && chrome.runtime) {
            // Override to prevent extension errors
            const originalSendMessage = chrome.runtime.sendMessage;
            if (originalSendMessage) {
                chrome.runtime.sendMessage = function() {
                    try {
                        return originalSendMessage.apply(this, arguments);
                    } catch (e) {
                        // Silently catch extension errors
                        return Promise.reject(e);
                    }
                };
            }
        }
    })();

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

        const toggleEdit = document.getElementById('toggleEdit');
        const toggleDelete = document.getElementById('toggleDelete');
        const actionButtons = document.querySelectorAll('.action-buttons');
        const editModal = new bootstrap.Modal(document.getElementById('editSubjectModal'));
        
        let editMode = false;
        let deleteMode = false;

        // Toggle Edit Mode
        toggleEdit.addEventListener('click', function() {
            editMode = !editMode;
            deleteMode = false;
            
            // Update UI states
            this.classList.toggle('btn-primary', editMode);
            this.classList.toggle('btn-outline-primary', !editMode);
            toggleDelete.classList.remove('btn-danger');
            toggleDelete.classList.add('btn-outline-danger');
            
            document.body.classList.toggle('edit-mode', editMode);
            document.body.classList.remove('delete-mode');
        });

        // Toggle Delete Mode
        toggleDelete.addEventListener('click', function() {
            deleteMode = !deleteMode;
            editMode = false;
            
            // Update UI states
            this.classList.toggle('btn-danger', deleteMode);
            this.classList.toggle('btn-outline-danger', !deleteMode);
            toggleEdit.classList.remove('btn-primary');
            toggleEdit.classList.add('btn-outline-primary');
            
            document.body.classList.toggle('delete-mode', deleteMode);
            document.body.classList.remove('edit-mode');
        });

        // Edit button click handler
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const subjectId = this.getAttribute('data-subject-id');
                const subjectName = this.getAttribute('data-subject-name');
                const yearLevel = this.getAttribute('data-year-level');
                const semester = this.getAttribute('data-semester');
                
                document.getElementById('edit_subject_id').value = subjectId;
                document.getElementById('edit_subject_name').value = subjectName;
                document.getElementById('edit_semester').value = semester;
                
                // Show/hide semester field based on grade level
                if (yearLevel == 11 || yearLevel == 12) {
                    document.getElementById('edit_semester_container').style.display = 'block';
                } else {
                    document.getElementById('edit_semester_container').style.display = 'none';
                }
                
                editModal.show();
            });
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

        // Manage browser history
        if (window.history && window.history.pushState) {
            window.history.pushState(null, null, window.location.href);
            
            window.addEventListener('popstate', function() {
                if (performance.navigation.type === 2) {
                    window.location.reload();
                }
            });
        }
        
        // Function to check if grade is 11 or 12 (Senior High)
        function isSeniorHigh(gradeLevelId) {
            return gradeLevelId == 11 || gradeLevelId == 12;
        }
        
        // Function to toggle semester and strand field visibility
        function toggleStrandField() {
            const yearLevelSelect = document.getElementById('year_level_id');
            const semesterContainer = document.querySelector('.semester-field');
            const strandContainer = document.querySelector('.strand-field');
            const selectedGradeId = yearLevelSelect.value;
            
            if (selectedGradeId && isSeniorHigh(selectedGradeId)) {
                // Show both semester and strand fields for Senior High
                semesterContainer.style.display = 'block';
                strandContainer.style.display = 'block';
                document.getElementById('strand_id').setAttribute('required', 'required');
            } else if (selectedGradeId) {
                // Show only semester field for other grades
                semesterContainer.style.display = 'none';
                strandContainer.style.display = 'none';
                document.getElementById('strand_id').removeAttribute('required');
            } else {
                // Hide both if no grade selected
                semesterContainer.style.display = 'none';
                strandContainer.style.display = 'none';
                document.getElementById('strand_id').removeAttribute('required');
            }
        }
        
        // Initial check on page load
        toggleStrandField();
        
        // Add event listener for changes to the year level dropdown
        document.getElementById('year_level_id').addEventListener('change', function() {
            toggleStrandField();
        });

        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert-notification');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // toggle submenu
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
            window.location.reload();
        }
    };
    </script>
</body>
</html>
<?php $conn->close(); ?>