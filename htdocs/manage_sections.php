<?php
session_start();
require 'db_connect.php';

// Auth check (only admins can manage sections)
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Set cache control headers
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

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

/* ==========================
   FETCH DATA
========================== */
// Get all year levels
$yearlevels = [];
$res = $conn->query("SELECT * FROM tbl_yearlevels ORDER BY education_stage, year_level_id");
while ($row = $res->fetch_assoc()) {
    $yearlevels[$row['year_level_id']] = $row;
}

// Get all strands
$strands = [];
$res = $conn->query("SELECT * FROM tbl_strands ORDER BY strand_name");
while ($row = $res->fetch_assoc()) {
    $strands[$row['strand_id']] = $row['strand_name'];
}

// Get all sections with year level + strand
$sections = [];
$sql = "
    SELECT s.section_id, s.section_name, s.year_level_id, s.strand_id,
           y.level_name, y.education_stage, st.strand_name
    FROM tbl_sections s
    JOIN tbl_yearlevels y ON s.year_level_id = y.year_level_id
    LEFT JOIN tbl_strands st ON s.strand_id = st.strand_id
    ORDER BY y.education_stage, y.year_level_id, st.strand_name, s.section_name
";
$res = $conn->query($sql);
while ($row = $res->fetch_assoc()) {
    $sections[] = $row;
}

// Get unique education stages for dropdown
$education_stages = [];
foreach ($yearlevels as $yl) {
    if (!in_array($yl['education_stage'], $education_stages)) {
        $education_stages[] = $yl['education_stage'];
    }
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
    <title>EduTrack - Manage Sections</title>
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

        /* Button Styles */
        .btn-primary {
            background-color: var(--secondary);
            border-color: var(--secondary);
        }

        .btn-primary:hover {
            background-color: #2980b9;
            border-color: #2980b9;
        }

        .btn-warning {
            background-color: var(--warning);
            border-color: var(--warning);
        }

        .btn-warning:hover {
            background-color: #e67e22;
            border-color: #e67e22;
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
            background-color: var(--danger);
            border-color: var(--danger);
        }

        .btn-danger:hover {
            background-color: #c0392b;
            border-color: #c0392b;
        }

        /* Section Card Styles */
        .section-card {
            border-left: 4px solid var(--accent);
            transition: all 0.3s;
            cursor: pointer;
        }

        .section-card:hover {
            background-color: rgba(0,0,0,0.02);
        }

        .section-card.selected {
            background-color: rgba(26, 188, 156, 0.1) !important;
            border-left-color: var(--accent);
            border-left-width: 6px;
        }

        .section-card.select-mode {
            background-color: rgba(52, 152, 219, 0.05);
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .section-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }

        /* Section card with checkbox on left */
        .section-card-content {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .section-checkbox {
            flex-shrink: 0;
            display: none;
        }

        .section-checkbox.select-mode {
            display: block;
        }

        .section-details {
            flex-grow: 1;
        }

        /* Filter styles */
        .filters-section { 
            background: white; 
            padding: 20px; 
            border-radius: var(--radius); 
            box-shadow: var(--shadow); 
            margin-bottom: 20px; 
        }

        /* Collapsible section headers */
        .education-stage-header {
            background: linear-gradient(135deg, var(--secondary), var(--primary));
            color: white;
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 15px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
        }

        .education-stage-header h3 {
            margin: 0;
            font-size: 1.5rem;
        }

        .education-stage-header .toggle-icon {
            transition: transform 0.3s;
        }

        .education-stage-header.collapsed .toggle-icon {
            transform: rotate(-90deg);
        }

        .grade-level-header {
            background: var(--light);
            padding: 12px 20px;
            border-radius: var(--radius);
            margin: 10px 0;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid var(--accent);
        }

        .grade-level-header h5 {
            margin: 0;
            color: var(--primary);
        }

        .grade-level-header .toggle-icon {
            transition: transform 0.3s;
            color: var(--text-light);
        }

        .grade-level-header.collapsed .toggle-icon {
            transform: rotate(-90deg);
        }

        .sections-container {
            margin-left: 20px;
        }

        .section-item {
            margin-bottom: 8px;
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
            
            .action-buttons {
                flex-wrap: nowrap;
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
            
            .section-actions {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .action-buttons {
                width: 100%;
                justify-content: space-between;
            }
            
            .action-buttons .btn {
                flex: 1;
                margin: 2px;
                text-align: center;
            }
            
            .sections-container {
                margin-left: 10px;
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
                        <li><a href="manage_sections.php" class="active">Sections</a></li>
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
                            <h1>Sections Management</h1>
                            <p>Organize class sections, assign students to appropriate groups, and manage academic divisions across different year levels</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-object-group"></i>
                        </div>
                    </div>
                </div>

                <!-- Page Header -->
                <div class="section-actions">
                    <h2>Manage Sections</h2>
                    <div class="action-buttons">
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSectionModal">
                            <i class="fas fa-plus"></i> Add Section
                        </button>
                        <button class="btn btn-warning" id="editSectionBtn">
                            <i class="fas fa-edit"></i> Edit Section
                        </button>
                        <button class="btn btn-danger" id="deleteSectionBtn">
                            <i class="fas fa-trash"></i> Delete Section
                        </button>
                        <button class="btn btn-secondary" id="cancelSelectionBtn" style="display: none;">
                            <i class="fas fa-times"></i> Cancel Selection
                        </button>
                    </div>
                </div>

                <!-- Filters Section -->
                <div class="filters-section">
                    <h5><i class="fas fa-filter"></i> Filter Sections</h5>
                    <div class="row">
                        <div class="col-md-4">
                            <label class="form-label">Education Stage</label>
                            <select id="filter_stage" class="form-select">
                                <option value="">All Education Stages</option>
                                <?php foreach ($education_stages as $stage): ?>
                                    <option value="<?= htmlspecialchars($stage) ?>"><?= htmlspecialchars($stage) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Grade Level</label>
                            <select id="filter_grade" class="form-select">
                                <option value="">All Grade Levels</option>
                                <?php foreach ($yearlevels as $yl): ?>
                                    <option value="<?= $yl['year_level_id'] ?>" data-stage="<?= htmlspecialchars($yl['education_stage']) ?>">
                                        <?= htmlspecialchars($yl['level_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Section</label>
                            <select id="filter_section" class="form-select">
                                <option value="">All Sections</option>
                                <?php foreach ($sections as $sec): ?>
                                    <option value="<?= $sec['section_id'] ?>" 
                                            data-stage="<?= htmlspecialchars($sec['education_stage']) ?>"
                                            data-grade="<?= $sec['year_level_id'] ?>">
                                        <?= htmlspecialchars($sec['section_name']) ?>
                                        <?php if ($sec['strand_name']): ?>
                                            - <?= htmlspecialchars($sec['strand_name']) ?>
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-12">
                            <button class="btn btn-secondary" onclick="clearFilters()">
                                <i class="fas fa-times"></i> Clear Filters
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Sections Display -->
                <div id="sections-container">
                    <!-- Sections Grouped -->
                    <?php
                    $current_stage = "";
                    $current_year = "";
                    $current_year_id = "";
                    
                    foreach ($sections as $sec) {
                        if ($current_stage !== $sec['education_stage']) {
                            if ($current_stage !== "") {
                                echo "</div></div></div>"; // close previous sections-container, grade-level, and education-stage
                            }
                            $current_stage = $sec['education_stage'];
                            echo "<div class='education-stage' data-stage='" . htmlspecialchars($current_stage) . "'>";
                            echo "<div class='education-stage-header collapsed' data-stage='" . htmlspecialchars($current_stage) . "'>";
                            echo "<h3>" . htmlspecialchars($current_stage) . "</h3>";
                            echo "<i class='fas fa-chevron-down toggle-icon'></i>";
                            echo "</div>";
                            echo "<div class='education-stage-content' style='display: none;'>";
                            $current_year = "";
                            $current_year_id = "";
                        }
                        
                        if ($current_year !== $sec['level_name']) {
                            if ($current_year !== "") {
                                echo "</div></div>"; // close previous sections-container and grade-level
                            }
                            $current_year = $sec['level_name'];
                            $current_year_id = $sec['year_level_id'];
                            echo "<div class='grade-level' data-grade='" . $current_year_id . "'>";
                            echo "<div class='grade-level-header collapsed' data-grade='" . $current_year_id . "'>";
                            echo "<h5>" . htmlspecialchars($current_year) . "</h5>";
                            echo "<i class='fas fa-chevron-down toggle-icon'></i>";
                            echo "</div>";
                            echo "<div class='sections-container' style='display: none;'>";
                        }
                        
                        echo "<div class='card p-3 mb-2 section-card section-item' 
                                    data-section-id='" . $sec['section_id'] . "'
                                    data-stage='" . htmlspecialchars($sec['education_stage']) . "'
                                    data-grade='" . $sec['year_level_id'] . "'
                                    data-name='" . htmlspecialchars($sec['section_name']) . "'
                                    data-year='" . $sec['year_level_id'] . "'
                                    data-strand='" . ($sec['strand_id'] ?: "") . "'>
                                <div class='section-card-content'>
                                    <div class='section-checkbox'>
                                        <input type='radio' name='selected_section' value='{$sec['section_id']}' 
                                            data-name='" . htmlspecialchars($sec['section_name']) . "' 
                                            data-year='{$sec['year_level_id']}' 
                                            data-strand='" . ($sec['strand_id'] ?: "") . "' 
                                            class='form-check-input'>
                                    </div>
                                    <div class='section-details'>
                                        <strong>" . htmlspecialchars($sec['section_name']) . "</strong>";
                        if ($sec['education_stage'] === "Senior High" && $sec['strand_name']) {
                            echo " - <em>" . htmlspecialchars($sec['strand_name']) . "</em>";
                        }
                        echo "          </div>
                                </div>
                              </div>";
                    }
                    
                    if ($current_stage !== "") {
                        echo "</div></div></div>"; // close final sections-container, grade-level, and education-stage
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Section Modal -->
    <div class="modal fade" id="addSectionModal" tabindex="-1">
      <div class="modal-dialog">
        <form action="process_sections.php" method="POST" class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Add Section</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
                <label class="form-label">Section Name</label>
                <input type="text" name="section_name" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Year Level</label>
                <select name="year_level_id" id="add_year_level_id" class="form-select" required>
                    <?php foreach ($yearlevels as $yl): ?>
                        <option value="<?= $yl['year_level_id'] ?>"><?= $yl['level_name'] ?> (<?= $yl['education_stage'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3" id="add_strand_container" style="display:none;">
                <label class="form-label">Strand (for SHS only)</label>
                <select name="strand_id" class="form-select">
                    <option value="">-- None --</option>
                    <?php foreach ($strands as $id => $name): ?>
                        <option value="<?= $id ?>"><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="add_section" class="btn btn-primary">Add Section</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Edit Section Modal -->
    <div class="modal fade" id="editSectionModal" tabindex="-1">
      <div class="modal-dialog">
        <form action="process_sections.php" method="POST" class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Edit Section</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="section_id" id="edit_section_id">
            <div class="mb-3">
                <label class="form-label">Section Name</label>
                <input type="text" name="section_name" id="edit_section_name" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Year Level</label>
                <select name="year_level_id" id="edit_year_level_id" class="form-select" required>
                    <?php foreach ($yearlevels as $yl): ?>
                        <option value="<?= $yl['year_level_id'] ?>"><?= $yl['level_name'] ?> (<?= $yl['education_stage'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3" id="edit_strand_container" style="display:none;">
                <label class="form-label">Strand (for SHS only)</label>
                <select name="strand_id" id="edit_strand_id" class="form-select">
                    <option value="">-- None --</option>
                    <?php foreach ($strands as $id => $name): ?>
                        <option value="<?= $id ?>"><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="update_section" class="btn btn-warning">Update Section</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Delete Section Modal -->
    <div class="modal fade" id="deleteSectionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="process_sections.php">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger">Delete Section</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="section_id" id="delete_section_id">
                        <p>Are you sure you want to delete this section?</p>
                        <p class="fw-bold" id="delete_section_name"></p>
                        <p class="text-danger">This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_section" class="btn btn-danger">Delete Section</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function confirmLogout() {
        if (confirm('Are you sure you want to logout?')) {
            localStorage.clear(); sessionStorage.clear(); return true;
        }
        return false;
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

        // Toggle submenu
        document.querySelectorAll(".has-submenu > a").forEach(link => {
            link.addEventListener("click", e => {
                e.preventDefault();
                link.parentElement.classList.toggle("open");
            });
        });
    });

    let selectedSection = null;
    let isSelectMode = false;
    let currentAction = '';
    
    // Enter selection mode when edit or delete is clicked
    document.getElementById('editSectionBtn').addEventListener('click', function() {
        enterSelectMode('edit');
    });

    document.getElementById('deleteSectionBtn').addEventListener('click', function() {
        enterSelectMode('delete');
    });

    // Cancel selection mode
    document.getElementById('cancelSelectionBtn').addEventListener('click', function() {
        exitSelectMode();
    });

    function enterSelectMode(action) {
        isSelectMode = true;
        currentAction = action;
        
        // Show radio buttons and selection mode styling
        document.querySelectorAll('.section-checkbox').forEach(checkbox => {
            checkbox.classList.add('select-mode');
        });
        
        document.querySelectorAll('.section-card').forEach(card => {
            card.classList.add('select-mode');
        });
        
        // Show cancel button, hide edit/delete buttons
        document.getElementById('cancelSelectionBtn').style.display = 'block';
        document.getElementById('editSectionBtn').style.display = 'none';
        document.getElementById('deleteSectionBtn').style.display = 'none';
        
        // Add click handler for radio buttons
        document.querySelectorAll('input[name="selected_section"]').forEach(radio => {
            radio.addEventListener('change', handleSectionSelection);
        });
    }

    function handleSectionSelection() {
        if (this.checked) {
            selectedSection = {
                id: this.value,
                name: this.getAttribute('data-name'),
                year: this.getAttribute('data-year'),
                strand: this.getAttribute('data-strand') || ""
            };
            
            // Show the appropriate modal based on action
            if (currentAction === 'edit') {
                showEditModal();
            } else if (currentAction === 'delete') {
                showDeleteModal();
            }
            
            // Exit selection mode after selection
            exitSelectMode();
        }
    }

    function exitSelectMode() {
        isSelectMode = false;
        currentAction = '';
        
        // Hide radio buttons and selection mode styling
        document.querySelectorAll('.section-checkbox').forEach(checkbox => {
            checkbox.classList.remove('select-mode');
        });
        
        document.querySelectorAll('.section-card').forEach(card => {
            card.classList.remove('select-mode');
        });
        
        // Reset radio buttons
        document.querySelectorAll('input[name="selected_section"]').forEach(radio => {
            radio.checked = false;
            radio.removeEventListener('change', handleSectionSelection);
        });
        
        // Show edit/delete buttons, hide cancel button
        document.getElementById('cancelSelectionBtn').style.display = 'none';
        document.getElementById('editSectionBtn').style.display = 'block';
        document.getElementById('deleteSectionBtn').style.display = 'block';
        
        selectedSection = null;
    }

    function showEditModal() {
        if (!selectedSection) return;
        
        document.getElementById('edit_section_id').value = selectedSection.id;
        document.getElementById('edit_section_name').value = selectedSection.name;
        document.getElementById('edit_year_level_id').value = selectedSection.year;
        document.getElementById('edit_strand_id').value = selectedSection.strand;
        toggleStrand(document.getElementById('edit_year_level_id'), 'edit_strand_container');
        
        // Show the modal using Bootstrap
        const editModal = new bootstrap.Modal(document.getElementById('editSectionModal'));
        editModal.show();
    }

    function showDeleteModal() {
        if (!selectedSection) return;
        
        document.getElementById('delete_section_id').value = selectedSection.id;
        document.getElementById('delete_section_name').textContent = selectedSection.name;
        
        // Show the modal using Bootstrap
        const deleteModal = new bootstrap.Modal(document.getElementById('deleteSectionModal'));
        deleteModal.show();
    }

    // Collapsible sections functionality
    document.addEventListener('click', function(e) {
        // Education stage header toggle
        if (e.target.closest('.education-stage-header')) {
            const header = e.target.closest('.education-stage-header');
            const content = header.nextElementSibling;
            const isCollapsed = header.classList.contains('collapsed');
            
            // Toggle current section
            header.classList.toggle('collapsed');
            if (isCollapsed) {
                content.style.display = 'block';
            } else {
                content.style.display = 'none';
            }
        }
        
        // Grade level header toggle
        if (e.target.closest('.grade-level-header')) {
            const header = e.target.closest('.grade-level-header');
            const content = header.nextElementSibling;
            const isCollapsed = header.classList.contains('collapsed');
            
            // Toggle current section
            header.classList.toggle('collapsed');
            if (isCollapsed) {
                content.style.display = 'block';
            } else {
                content.style.display = 'none';
            }
        }
    });

    // Filter functionality
    const filterStage = document.getElementById('filter_stage');
    const filterGrade = document.getElementById('filter_grade');
    const filterSection = document.getElementById('filter_section');

    // Update grade dropdown based on selected stage
    filterStage.addEventListener('change', function() {
        const selectedStage = this.value;
        
        // Reset other filters
        filterGrade.value = '';
        filterSection.value = '';
        
        // Update grade dropdown options
        updateGradeDropdown(selectedStage);
        updateSectionDropdown();
        filterSections();
    });

    function updateGradeDropdown(selectedStage) {
        const gradeOptions = filterGrade.querySelectorAll('option');
        
        gradeOptions.forEach(option => {
            if (option.value === '') {
                option.style.display = 'block';
                return;
            }
            
            const optionStage = option.getAttribute('data-stage');
            option.style.display = (!selectedStage || optionStage === selectedStage) ? 'block' : 'none';
        });
    }

    // Update section dropdown based on selected stage and grade
    filterGrade.addEventListener('change', function() {
        filterSection.value = '';
        updateSectionDropdown();
        filterSections();
    });

    filterSection.addEventListener('change', filterSections);

    function updateSectionDropdown() {
        const selectedStage = filterStage.value;
        const selectedGrade = filterGrade.value;
        const sectionOptions = filterSection.querySelectorAll('option');
        
        sectionOptions.forEach(option => {
            if (option.value === '') {
                option.style.display = 'block';
                return;
            }
            
            const optionStage = option.getAttribute('data-stage');
            const optionGrade = option.getAttribute('data-grade');
            
            let show = true;
            if (selectedStage && optionStage !== selectedStage) show = false;
            if (selectedGrade && optionGrade !== selectedGrade) show = false;
            
            option.style.display = show ? 'block' : 'none';
        });
    }

    function filterSections() {
        const selectedStage = filterStage.value;
        const selectedGrade = filterGrade.value;
        const selectedSectionId = filterSection.value;
        
        const sectionItems = document.querySelectorAll('.section-item');
        const educationStages = document.querySelectorAll('.education-stage');
        
        // First, show all items if no filters are selected
        if (!selectedStage && !selectedGrade && !selectedSectionId) {
            sectionItems.forEach(item => item.style.display = 'block');
            educationStages.forEach(stage => {
                stage.style.display = 'block';
                // Collapse all sections when no filter is applied
                const header = stage.querySelector('.education-stage-header');
                const content = stage.querySelector('.education-stage-content');
                header.classList.add('collapsed');
                content.style.display = 'none';
            });
            document.querySelectorAll('.grade-level').forEach(grade => {
                const header = grade.querySelector('.grade-level-header');
                const content = grade.querySelector('.sections-container');
                header.classList.add('collapsed');
                content.style.display = 'none';
            });
            return;
        }
        
        // Show/hide individual sections
        sectionItems.forEach(item => {
            const itemStage = item.getAttribute('data-stage');
            const itemGrade = item.getAttribute('data-grade');
            const itemSection = item.getAttribute('data-section-id');
            
            let show = true;
            if (selectedStage && itemStage !== selectedStage) show = false;
            if (selectedGrade && itemGrade !== selectedGrade) show = false;
            if (selectedSectionId && itemSection !== selectedSectionId) show = false;
            
            item.style.display = show ? 'block' : 'none';
        });
        
        // Show/hide education stage headers and their content
        educationStages.forEach(stage => {
            const stageValue = stage.getAttribute('data-stage');
            const visibleSections = stage.querySelectorAll('.section-item[style="display: block"]');
            const hasVisibleSections = visibleSections.length > 0;
            
            if (!selectedStage || stageValue === selectedStage) {
                stage.style.display = hasVisibleSections ? 'block' : 'none';
                // Expand education stage when filtered
                if (hasVisibleSections) {
                    const header = stage.querySelector('.education-stage-header');
                    const content = stage.querySelector('.education-stage-content');
                    header.classList.remove('collapsed');
                    content.style.display = 'block';
                }
            } else {
                stage.style.display = 'none';
            }
        });
        
        // Show/hide grade level headers within each education stage
        document.querySelectorAll('.grade-level').forEach(grade => {
            const gradeValue = grade.getAttribute('data-grade');
            const visibleSections = grade.querySelectorAll('.section-item[style="display: block"]');
            const hasVisibleSections = visibleSections.length > 0;
            
            if (!selectedGrade || gradeValue === selectedGrade) {
                grade.style.display = hasVisibleSections ? 'block' : 'none';
                // Expand grade level when filtered
                if (hasVisibleSections) {
                    const header = grade.querySelector('.grade-level-header');
                    const content = grade.querySelector('.sections-container');
                    header.classList.remove('collapsed');
                    content.style.display = 'block';
                }
            } else {
                grade.style.display = 'none';
            }
        });
    }

    function clearFilters() {
        filterStage.value = '';
        filterGrade.value = '';
        filterSection.value = '';
        
        // Reset grade and section dropdowns
        updateGradeDropdown('');
        updateSectionDropdown();
        
        // Show all sections but keep them collapsed
        document.querySelectorAll('.section-item, .education-stage, .grade-level').forEach(item => {
            item.style.display = 'block';
        });
        
        // Collapse all sections
        document.querySelectorAll('.education-stage-header').forEach(header => {
            header.classList.add('collapsed');
            header.nextElementSibling.style.display = 'none';
        });
        
        document.querySelectorAll('.grade-level-header').forEach(header => {
            header.classList.add('collapsed');
            header.nextElementSibling.style.display = 'none';
        });
    }

    // Show/hide strand dynamically
    function toggleStrand(selectElem, containerId) {
        const value = parseInt(selectElem.value);
        const container = document.getElementById(containerId);
        if (value === 11 || value === 12) {
            container.style.display = 'block';
        } else {
            container.style.display = 'none';
            container.querySelector('select').value = '';
        }
    }

    const addYearLevel = document.getElementById('add_year_level_id');
    addYearLevel.addEventListener('change', () => toggleStrand(addYearLevel, 'add_strand_container'));
    window.addEventListener('DOMContentLoaded', () => toggleStrand(addYearLevel, 'add_strand_container'));

    const editYearLevel = document.getElementById('edit_year_level_id');
    editYearLevel.addEventListener('change', () => toggleStrand(editYearLevel, 'edit_strand_container'));

    // Initialize all sections as collapsed
    window.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.education-stage-header').forEach(header => {
            header.classList.add('collapsed');
        });
        document.querySelectorAll('.grade-level-header').forEach(header => {
            header.classList.add('collapsed');
        });
    });
    </script>
</body>
</html>