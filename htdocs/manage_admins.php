<?php
session_start();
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
        // Update session for future use
        $_SESSION['fullname'] = $adminName;
    }
} catch (Exception $e) {
    // If database fetch fails, use session fallbacks
    if (isset($_SESSION['fullname']) && !empty($_SESSION['fullname'])) {
        $adminName = $_SESSION['fullname'];
        $adminInitial = substr($_SESSION['fullname'], 0, 1);
    } elseif (isset($_SESSION['username'])) {
        $adminName = $_SESSION['username'];
        $adminInitial = substr($_SESSION['username'], 0, 1);
    }
}

// Handle Add Admin
if (isset($_POST['add_admin'])) {
    $first_name = $conn->real_escape_string($_POST['first_name']);
    $last_name = $conn->real_escape_string($_POST['last_name']);
    $email = $conn->real_escape_string($_POST['email']);
    $contact_number = $conn->real_escape_string($_POST['contact_number']);

    $password = password_hash('admin123', PASSWORD_DEFAULT);
    $role = 'admin';

    // Check for duplicate email
    $check = $conn->prepare("SELECT * FROM tbl_accounts WHERE email=?");
    $check->bind_param("s", $email);
    $check->execute();
    $result = $check->get_result();

    if($result->num_rows > 0){
        $error_msg = "Email '$email' already exists!";
    } else {
        // Use email as username
        $username = $email;
        
        $stmt = $conn->prepare("INSERT INTO tbl_accounts (username, password, role, first_name, last_name, email, contact_number) 
                                VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $username, $password, $role, $first_name, $last_name, $email, $contact_number);
        
        if ($stmt->execute()) {
            header("Location: manage_admins.php?success=1");
            exit();
        } else {
            $error_msg = "Error: " . $conn->error;
        }
    }
}

// Handle Update Admin
if (isset($_POST['update_admin'])) {
    $account_id = $conn->real_escape_string($_POST['account_id']);
    $first_name = $conn->real_escape_string($_POST['first_name']);
    $last_name = $conn->real_escape_string($_POST['last_name']);
    $email = $conn->real_escape_string($_POST['email']);
    $contact_number = $conn->real_escape_string($_POST['contact_number']);

    // Check for duplicate email (excluding current admin)
    $check = $conn->prepare("SELECT * FROM tbl_accounts WHERE email=? AND account_id != ?");
    $check->bind_param("si", $email, $account_id);
    $check->execute();
    $result = $check->get_result();

    if($result->num_rows > 0){
        $error_msg = "Email '$email' already exists!";
    } else {
        // Update both username and email to the same value
        $stmt = $conn->prepare("UPDATE tbl_accounts SET username=?, first_name=?, last_name=?, email=?, contact_number=? WHERE account_id=?");
        $stmt->bind_param("sssssi", $email, $first_name, $last_name, $email, $contact_number, $account_id);
        
        if ($stmt->execute()) {
            header("Location: manage_admins.php?success=2");
            exit();
        } else {
            $error_msg = "Error: " . $conn->error;
        }
    }
}

// Handle Delete Admin
if (isset($_POST['delete_admin'])) {
    $account_id = $conn->real_escape_string($_POST['account_id']);
    
    // Prevent deleting own account
    if ($account_id == $_SESSION['account_id']) {
        $error_msg = "You cannot delete your own account!";
    } else {
        $stmt = $conn->prepare("DELETE FROM tbl_accounts WHERE account_id=?");
        $stmt->bind_param("i", $account_id);
        
        if ($stmt->execute()) {
            header("Location: manage_admins.php?success=3");
            exit();
        } else {
            $error_msg = "Error: " . $conn->error;
        }
    }
}

// Show success messages if redirected
if(isset($_GET['success'])){
    if($_GET['success']==1) $success_msg = "Admin added successfully!";
    if($_GET['success']==2) $success_msg = "Admin updated successfully!";
    if($_GET['success']==3) $success_msg = "Admin deleted successfully!";
}

// Fetch all admins
$admins = $conn->query("SELECT account_id, username, first_name, last_name, email, contact_number, created_at 
                       FROM tbl_accounts 
                       WHERE role = 'admin'");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Manage Admins</title>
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
            background: rgba(0, 0, 0, 0.1);
        }

        .has-submenu > a::after {
            content: "▸";
            float: right;
            transition: transform 0.3s;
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

        /* Action Buttons */
        .actions-container {
            background-color: white;
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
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
            background-color: var(--danger);
            border-color: var(--danger);
        }

        .btn-danger:hover {
            background-color: #c0392b;
            border-color: #c0392b;
        }

        /* Modal Styles */
        .modal-header {
            background-color: var(--primary);
            color: white;
        }

        .modal-header.warning-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--dark) 100%);
            color: white;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .warning-icon {
            color: #f39c12;
            font-size: 3rem;
            margin-bottom: 15px;
        }

        .warning-content {
            text-align: center;
            padding: 20px 0;
        }

        .warning-text {
            font-size: 1.1rem;
            color: var(--dark);
            margin-bottom: 10px;
        }

        .warning-subtext {
            color: #e74c3c;
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* Alert Styles */
        .alert-success {
            background-color: #d4edda;
            border-color: #c3e6cb;
            color: #155724;
        }

        .alert-danger {
            background-color: #f8d7da;
            border-color: #f5c6cb;
            color: #721c24;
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

        /* Notification Styles */
        .notification-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
            max-width: 350px;
        }

        .notification {
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            border-radius: 8px;
            margin-bottom: 15px;
            transform: translateX(100%);
            opacity: 0;
            transition: transform 0.4s ease-out, opacity 0.4s ease-out;
        }

        .notification.show {
            transform: translateX(0);
            opacity: 1;
        }

        .notification.hide {
            transform: translateX(100%);
            opacity: 0;
        }

        .notification-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 4px;
            background-color: rgba(255,255,255,0.7);
            width: 100%;
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 5s linear;
        }

        .notification-progress.running {
            transform: scaleX(1);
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
            
            .actions-container {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .action-buttons {
                width: 100%;
                flex-wrap: wrap;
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
                        <li><a href="manage_admins.php" class="active">Manage Admins</a></li>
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
                            <h1>Admin Accounts Management</h1>
                            <p>Manage administrator accounts, control system access, and maintain administrative privileges</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-user-shield"></i>
                        </div>
                    </div>
                </div>

                <!-- Notification Container -->
                <div class="notification-container" id="notificationContainer">
                    <!-- Notifications will be dynamically inserted here -->
                </div>

                <!-- Success/Error Messages -->
                <?php if(isset($success_msg)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i> <?= $success_msg ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if(isset($error_msg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i> <?= $error_msg ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Action Buttons Container -->
                <div class="actions-container">
                    <h4 class="mb-0">Admin Accounts</h4>
                    <div class="action-buttons">
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addAdminModal">
                            <i class="fas fa-plus me-1"></i> Add Admin
                        </button>
                        <button class="btn btn-primary" id="editSelectedBtn" style="display: none;" data-bs-toggle="modal" data-bs-target="#editAdminModal">
                            <i class="fas fa-edit me-1"></i> Edit Admin
                        </button>
                        <button class="btn btn-danger" id="deleteSelectedBtn" style="display: none;" data-bs-toggle="modal" data-bs-target="#deleteAdminModal">
                            <i class="fas fa-trash me-1"></i> Delete Admin
                        </button>
                    </div>
                </div>

                <!-- Admins Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>
                                            <input type="checkbox" id="selectAll" class="form-check-input">
                                        </th>
                                        <th>ID</th>
                                        <th>Email</th>
                                        <th>Full Name</th>
                                        <th>Contact</th>
                                        <th>Created At</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if($admins->num_rows > 0): 
                                        while($admin = $admins->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" class="form-check-input admin-checkbox" 
                                                       data-admin='<?= json_encode($admin) ?>' 
                                                       value="<?= $admin['account_id'] ?>">
                                            </td>
                                            <td><?= $admin['account_id'] ?></td>
                                            <td><?= htmlspecialchars($admin['email']) ?></td>
                                            <td><?= htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']) ?></td>
                                            <td><?= htmlspecialchars($admin['contact_number']) ?></td>
                                            <td><?= $admin['created_at'] ?></td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4">
                                                <i class="fas fa-user-shield fa-2x text-muted mb-2"></i>
                                                <p class="text-muted">No admin accounts found.</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Admin Modal -->
    <div class="modal fade" id="addAdminModal" tabindex="-1" aria-labelledby="addAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i> Add Admin</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if(isset($error_msg)) echo "<div class='error'>$error_msg</div>"; ?>
                        
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">First Name</label>
                            <input type="text" name="first_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Last Name</label>
                            <input type="text" name="last_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contact Number</label>
                            <input type="text" name="contact_number" class="form-control" required>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> Default password will be <strong>"admin123"</strong>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="add_admin" class="btn btn-success">Add Admin</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Admin Modal -->
    <div class="modal fade" id="editAdminModal" tabindex="-1" aria-labelledby="editAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-edit me-2"></i> Edit Admin</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="account_id" id="edit_account_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">First Name</label>
                            <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Last Name</label>
                            <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contact Number</label>
                            <input type="text" name="contact_number" id="edit_contact_number" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="update_admin" class="btn btn-primary">Update Admin</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Admin Modal -->
    <div class="modal fade" id="deleteAdminModal" tabindex="-1" aria-labelledby="deleteAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <div class="modal-header warning-header">
                        <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i> Confirm Deletion</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="account_id" id="delete_account_id">
                        <div class="warning-content">
                            <div class="warning-icon">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="warning-text">
                                Are you sure you want to delete <strong id="delete_admin_name"></strong>?
                            </div>
                            <div class="warning-subtext">
                                <i class="fas fa-info-circle me-1"></i>
                                This action cannot be undone and will permanently remove this admin account.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-1"></i> Cancel
                        </button>
                        <button type="submit" name="delete_admin" class="btn btn-danger">
                            <i class="fas fa-trash me-1"></i> Delete Admin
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

        // Notification system
        function showNotification(message, type = 'success') {
            const notificationContainer = document.getElementById('notificationContainer');
            const notificationId = 'notification-' + Date.now();
            
            const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            
            const notification = document.createElement('div');
            notification.id = notificationId;
            notification.className = `notification alert ${alertClass} alert-dismissible fade show`;
            notification.innerHTML = `
                <i class="fas ${icon} me-2"></i> ${message}
                <button type="button" class="btn-close" onclick="dismissNotification('${notificationId}')"></button>
                <div class="notification-progress"></div>
            `;
            
            notificationContainer.appendChild(notification);
            
            // Trigger animation
            setTimeout(() => {
                notification.classList.add('show');
                
                // Start progress bar
                setTimeout(() => {
                    const progressBar = notification.querySelector('.notification-progress');
                    progressBar.classList.add('running');
                }, 50);
            }, 10);
            
            // Auto-dismiss after 5 seconds
            const autoDismissTimer = setTimeout(() => {
                dismissNotification(notificationId);
            }, 5000);
            
            // Store timer reference for potential cleanup
            notification.autoDismissTimer = autoDismissTimer;
            
            // Pause dismissal on hover
            notification.addEventListener('mouseenter', () => {
                clearTimeout(autoDismissTimer);
                const progressBar = notification.querySelector('.notification-progress');
                progressBar.classList.remove('running');
                progressBar.style.width = progressBar.offsetWidth + 'px';
            });
            
            // Resume dismissal when mouse leaves
            notification.addEventListener('mouseleave', () => {
                const progressBar = notification.querySelector('.notification-progress');
                progressBar.classList.add('running');
                
                notification.autoDismissTimer = setTimeout(() => {
                    dismissNotification(notificationId);
                }, 5000);
            });
        }

        function dismissNotification(notificationId) {
            const notification = document.getElementById(notificationId);
            if (notification) {
                // Clear any active timer
                if (notification.autoDismissTimer) {
                    clearTimeout(notification.autoDismissTimer);
                }
                
                // Start hide animation
                notification.classList.remove('show');
                notification.classList.add('hide');
                
                // Remove from DOM after animation completes
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 400);
            }
        }

        // Check for success messages from PHP and show notifications
        document.addEventListener('DOMContentLoaded', function() {
            <?php if(isset($_GET['success'])): ?>
                <?php if($_GET['success'] == 1): ?>
                    showNotification('Admin added successfully!');
                <?php elseif($_GET['success'] == 2): ?>
                    showNotification('Admin updated successfully!');
                <?php elseif($_GET['success'] == 3): ?>
                    showNotification('Admin deleted successfully!');
                <?php endif; ?>
                
                // Clean URL without reloading
                const url = new URL(window.location);
                url.searchParams.delete('success');
                window.history.replaceState({}, '', url);
            <?php endif; ?>
            
            <?php if(isset($error_msg)): ?>
                showNotification('<?= addslashes($error_msg) ?>', 'error');
            <?php endif; ?>
        });

        let selectedAdmin = null;

        // Handle checkbox selection
        document.addEventListener('DOMContentLoaded', function() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.admin-checkbox');
            const editBtn = document.getElementById('editSelectedBtn');
            const deleteBtn = document.getElementById('deleteSelectedBtn');

            // Select all functionality
            selectAll.addEventListener('change', function() {
                checkboxes.forEach(checkbox => {
                    checkbox.checked = this.checked;
                });
                updateActionButtons();
            });

            // Individual checkbox handling
            checkboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    const checkedBoxes = document.querySelectorAll('.admin-checkbox:checked');
                    selectAll.checked = checkedBoxes.length === checkboxes.length;
                    selectAll.indeterminate = checkedBoxes.length > 0 && checkedBoxes.length < checkboxes.length;
                    updateActionButtons();
                });
            });

            function updateActionButtons() {
                const checkedBoxes = document.querySelectorAll('.admin-checkbox:checked');
                if (checkedBoxes.length === 1) {
                    selectedAdmin = JSON.parse(checkedBoxes[0].getAttribute('data-admin'));
                    editBtn.style.display = 'inline-block';
                    deleteBtn.style.display = 'inline-block';
                } else if (checkedBoxes.length > 1) {
                    editBtn.style.display = 'none';
                    deleteBtn.style.display = 'inline-block';
                } else {
                    editBtn.style.display = 'none';
                    deleteBtn.style.display = 'none';
                    selectedAdmin = null;
                }
            }
        });

        // Pre-fill Edit Modal
        var editModal = document.getElementById('editAdminModal');
        editModal.addEventListener('show.bs.modal', function (event) {
            if (selectedAdmin) {
                document.getElementById('edit_account_id').value = selectedAdmin.account_id;
                document.getElementById('edit_email').value = selectedAdmin.email;
                document.getElementById('edit_first_name').value = selectedAdmin.first_name;
                document.getElementById('edit_last_name').value = selectedAdmin.last_name;
                document.getElementById('edit_contact_number').value = selectedAdmin.contact_number;
            }
        });

        // Pre-fill Delete Modal
        var deleteModal = document.getElementById('deleteAdminModal');
        deleteModal.addEventListener('show.bs.modal', function (event) {
            if (selectedAdmin) {
                document.getElementById('delete_account_id').value = selectedAdmin.account_id;
                document.getElementById('delete_admin_name').textContent = selectedAdmin.first_name + ' ' + selectedAdmin.last_name;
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

        // toggle submenu
        document.querySelectorAll(".has-submenu > a").forEach(link => {
            link.addEventListener("click", e => {
                e.preventDefault();
                link.parentElement.classList.toggle("open");
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>