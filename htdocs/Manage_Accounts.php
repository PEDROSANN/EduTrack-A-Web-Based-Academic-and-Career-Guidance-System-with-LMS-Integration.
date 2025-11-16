<?php
// Manage_Accounts.php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

// Check if user is logged in and is an admin
if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php?session_expired=1");
    exit();
}

// Database connection
$host = "sql210.infinityfree.com";
$user = "if0_40265243";
$pass = "rjL6bzbfrgcc";
$dbname = "if0_40265243_school_portal";

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch admin details for display
$adminName = 'Administrator';
$adminInitial = 'A';
try {
    $adminStmt = $conn->prepare("SELECT first_name, last_name, username FROM tbl_accounts WHERE account_id = ?");
    $adminStmt->bind_param("i", $_SESSION['account_id']);
    $adminStmt->execute();
    $adminData = $adminStmt->get_result()->fetch_assoc();
    
    if ($adminData) {
        $adminName = $adminData['first_name'] . ' ' . $adminData['last_name'];
        $adminInitial = strtoupper(substr($adminData['first_name'], 0, 1));
        $_SESSION['fullname'] = $adminName;
    }
} catch (Exception $e) {
    if (isset($_SESSION['fullname']) && !empty($_SESSION['fullname'])) {
        $adminName = $_SESSION['fullname'];
        $adminInitial = substr($_SESSION['fullname'], 0, 1);
    } elseif (isset($_SESSION['username'])) {
        $adminName = $_SESSION['username'];
        $adminInitial = substr($_SESSION['username'], 0, 1);
    }
}

$message = "";
$message_type = "";

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $account_id = $conn->real_escape_string($_POST['account_id']);
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validate passwords
    if ($new_password !== $confirm_password) {
        $message = "Passwords do not match!";
        $message_type = "error";
    } elseif (strlen($new_password) < 6) {
        $message = "Password must be at least 6 characters long!";
        $message_type = "error";
    } else {
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update password in database
        $update_sql = "UPDATE tbl_accounts SET password = ? WHERE account_id = ?";
        $stmt = $conn->prepare($update_sql);
        $stmt->bind_param("si", $hashed_password, $account_id);
        
        if ($stmt->execute()) {
            // Log the action
            $admin_id = $_SESSION['account_id'];
            $action = "Password Changed for Account ID: " . $account_id;
            $log_sql = "INSERT INTO tbl_audit_logs (account_id, action) VALUES (?, ?)";
            $log_stmt = $conn->prepare($log_sql);
            $log_stmt->bind_param("is", $admin_id, $action);
            $log_stmt->execute();
            $log_stmt->close();
            
            $message = "Password updated successfully!";
            $message_type = "success";
        } else {
            $message = "Error updating password: " . $conn->error;
            $message_type = "error";
        }
        $stmt->close();
    }
}

// Get search and filter parameters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$roleFilter = isset($_GET['role']) ? $_GET['role'] : '';

// Build the query
$sql = "SELECT account_id, username, role, first_name, last_name, email, created_at 
        FROM tbl_accounts WHERE 1=1";
$params = [];
$types = "";

if (!empty($search)) {
    $sql .= " AND (username LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $types .= "ssss";
}

if (!empty($roleFilter)) {
    $sql .= " AND role = ?";
    $params[] = $roleFilter;
    $types .= "s";
}

$sql .= " ORDER BY role, username";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$accounts_result = $stmt->get_result();

// Get account counts
$counts_sql = "SELECT role, COUNT(*) as count FROM tbl_accounts GROUP BY role";
$counts_result = $conn->query($counts_sql);
$counts = [];
while ($row = $counts_result->fetch_assoc()) {
    $counts[$row['role']] = $row['count'];
}
$total_accounts = array_sum($counts);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>Password Management - EduTrack</title>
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

        /* Sidebar */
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

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            border-radius: var(--radius);
            padding: 20px;
            box-shadow: var(--shadow);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.15);
        }

        .stat-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .stat-card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .stat-card-icon.admin {
            background: rgba(231, 76, 60, 0.1);
            color: var(--danger);
        }

        .stat-card-icon.teacher {
            background: rgba(243, 156, 18, 0.1);
            color: var(--warning);
        }

        .stat-card-icon.student {
            background: rgba(52, 152, 219, 0.1);
            color: var(--secondary);
        }

        .stat-card-icon.parent {
            background: rgba(26, 188, 156, 0.1);
            color: var(--accent);
        }

        .stat-card-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary);
        }

        .stat-card-label {
            color: var(--text-light);
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Card Styles */
        .card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 20px;
            overflow: hidden;
        }

        .card-header {
            padding: 15px 20px;
            background: var(--primary);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h5 {
            margin: 0;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 20px;
        }

        /* Search and Filter Section */
        .search-filter-section {
            background: white;
            padding: 20px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }

        .search-filter-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 15px;
        }

        @media (min-width: 768px) {
            .search-filter-grid {
                grid-template-columns: 1fr auto auto;
            }
        }

        /* Alert Styles */
        .alert {
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .btn-close {
            background: transparent;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            color: inherit;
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
            white-space: nowrap;
        }

        tbody tr {
            transition: all 0.3s;
        }

        tbody tr:hover {
            background-color: rgba(0,0,0,0.02);
        }

        tbody tr.editable {
            cursor: pointer;
        }

        tbody tr.editable:hover {
            background-color: rgba(52, 152, 219, 0.1);
            transform: translateX(5px);
            border-left: 3px solid var(--secondary);
        }

        tbody tr.editable:active {
            background-color: rgba(52, 152, 219, 0.2);
        }

        /* Badge Styles */
        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .badge-admin {
            background: var(--danger);
            color: white;
        }

        .badge-teacher {
            background: var(--warning);
            color: white;
        }

        .badge-student {
            background: var(--secondary);
            color: white;
        }

        .badge-parent {
            background: var(--accent);
            color: white;
        }

        /* Button Styles */
        .btn {
            padding: 8px 16px;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-primary {
            background: var(--secondary);
            color: white;
        }

        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #27ae60;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }

        /* Form Styles */
        .form-label {
            font-weight: 600;
            margin-bottom: 5px;
            display: block;
            color: var(--dark);
        }

        .form-control, .form-select {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            transition: border 0.3s;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--secondary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }

        .form-control:read-only {
            background-color: #f8f9fa;
        }

        .mb-3 {
            margin-bottom: 15px;
        }

        .form-text {
            font-size: 0.85rem;
            color: var(--text-light);
            margin-top: 5px;
            display: block;
        }

        /* Password Strength Indicator */
        .password-strength {
            height: 5px;
            margin-top: 5px;
            border-radius: 2px;
            transition: all 0.3s ease;
            background: #eee;
        }

        .strength-weak {
            background: linear-gradient(to right, var(--danger) 33%, #eee 33%);
        }

        .strength-medium {
            background: linear-gradient(to right, var(--warning) 66%, #eee 66%);
        }

        .strength-strong {
            background: var(--success);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            animation: fadeIn 0.3s;
        }

        .modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-dialog {
            background: white;
            border-radius: var(--radius);
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideIn 0.3s;
        }

        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--primary);
            color: white;
        }

        .modal-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin: 0;
        }

        .modal-body {
            padding: 20px;
        }

        .modal-footer {
            padding: 20px;
            border-top: 1px solid #eee;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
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

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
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
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .card-body {
                padding: 15px;
            }
            
            .table-responsive {
                font-size: 0.85rem;
            }
            
            th, td {
                padding: 8px 10px;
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

                <li class="has-submenu open">
                    <a href="#"><i class="fas fa-users-cog"></i> Manage Users</a>
                    <ul class="submenu">
                        <li><a href="manage_student.php">Manage Students</a></li>
                        <li><a href="manage_teachers.php">Teachers Assignments</a></li>
                        <li><a href="manage_teacheracc.php">Teachers Accounts</a></li>
                        <li><a href="manage_parents.php">Parent Accounts</a></li>
                        <li><a href="create_account.php">Create Accounts</a></li>
                        <li><a href="manage_admins.php">Manage Admins</a></li>
                        <li><a href="Manage_Accounts.php" class="active">Password Management</a></li>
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

                <li><a href="logout.php" class="text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="content-area" id="contentArea">
                <!-- Welcome Banner -->
                <div class="welcome-banner">
                    <div class="welcome-content">
                        <div class="welcome-text">
                            <h1>Password Management</h1>
                            <p>Manage and reset user account passwords securely</p>
                        </div>
                        <div class="welcome-icon">
                            <i class="fas fa-key"></i>
                        </div>
                    </div>
                </div>

                <!-- Message Alert -->
                <?php if ($message): ?>
                <div class="alert <?= $message_type === 'success' ? 'alert-success' : 'alert-danger' ?>">
                    <span><i class="fas fa-<?= $message_type === 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i><?= htmlspecialchars($message) ?></span>
                    <button type="button" class="btn-close" onclick="this.parentElement.style.display='none'">&times;</button>
                </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-card-header">
                            <div>
                                <div class="stat-card-value"><?= $total_accounts ?></div>
                                <div class="stat-card-label">Total Accounts</div>
                            </div>
                            <div class="stat-card-icon admin">
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-card-header">
                            <div>
                                <div class="stat-card-value"><?= $counts['admin'] ?? 0 ?></div>
                                <div class="stat-card-label">Admins</div>
                            </div>
                            <div class="stat-card-icon admin">
                                <i class="fas fa-user-shield"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-card-header">
                            <div>
                                <div class="stat-card-value"><?= $counts['teacher'] ?? 0 ?></div>
                                <div class="stat-card-label">Teachers</div>
                            </div>
                            <div class="stat-card-icon teacher">
                                <i class="fas fa-chalkboard-teacher"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-card-header">
                            <div>
                                <div class="stat-card-value"><?= $counts['student'] ?? 0 ?></div>
                                <div class="stat-card-label">Students</div>
                            </div>
                            <div class="stat-card-icon student">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-card-header">
                            <div>
                                <div class="stat-card-value"><?= $counts['parent'] ?? 0 ?></div>
                                <div class="stat-card-label">Parents</div>
                            </div>
                            <div class="stat-card-icon parent">
                                <i class="fas fa-user-friends"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Search and Filter Section -->
                <div class="search-filter-section">
                    <form method="GET" action="">
                        <div class="search-filter-grid">
                            <div class="mb-3 mb-md-0">
                                <label class="form-label">Search Accounts</label>
                                <input type="text" class="form-control" placeholder="Search by username, name, or email..." name="search" value="<?= htmlspecialchars($search) ?>">
                            </div>
                            <div class="mb-3 mb-md-0">
                                <label class="form-label">Filter by Role</label>
                                <select class="form-select" name="role">
                                    <option value="">All Roles</option>
                                    <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                                    <option value="teacher" <?= $roleFilter === 'teacher' ? 'selected' : '' ?>>Teacher</option>
                                    <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>Student</option>
                                    <option value="parent" <?= $roleFilter === 'parent' ? 'selected' : '' ?>>Parent</option>
                                </select>
                            </div>
                            <div style="display: flex; align-items: flex-end; gap: 10px;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search"></i> Search
                                </button>
                                <?php if (!empty($search) || !empty($roleFilter)): ?>
                                <a href="Manage_Accounts.php" class="btn btn-secondary">
                                    <i class="fas fa-redo"></i> Reset
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Accounts Table Card -->
                <div class="card">
                    <div class="card-header">
                        <h5>
                            <i class="fas fa-users"></i>
                            User Accounts
                        </h5>
                        <button class="btn btn-success btn-sm" id="editModeBtn">
                            <i class="fas fa-edit"></i>
                            Edit Mode
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if ($accounts_result->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table id="accountsTable">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Username</th>
                                        <th>Name</th>
                                        <th>Role</th>
                                        <th>Email</th>
                                        <th>Created</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($account = $accounts_result->fetch_assoc()): ?>
                                    <tr class="account-row" 
                                        data-account-id="<?= $account['account_id'] ?>"
                                        data-username="<?= htmlspecialchars($account['username']) ?>">
                                        <td><?= htmlspecialchars($account['account_id']) ?></td>
                                        <td><strong><?= htmlspecialchars($account['username']) ?></strong></td>
                                        <td><?= htmlspecialchars($account['first_name'] . ' ' . $account['last_name']) ?></td>
                                        <td>
                                            <span class="badge badge-<?= $account['role'] ?>">
                                                <?= ucfirst($account['role']) ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars($account['email'] ?? 'N/A') ?></td>
                                        <td><?= date('M j, Y', strtotime($account['created_at'])) ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-users fa-3x text-muted mb-3"></i>
                            <h4>No accounts found</h4>
                            <p class="text-muted"><?= !empty($search) || !empty($roleFilter) ? 'Try adjusting your search filters' : 'No accounts available' ?></p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Change Password Modal -->
    <div class="modal" id="changePasswordModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-key"></i>
                        Change Password
                    </h5>
                    <button type="button" class="btn-close" data-dismiss="modal" style="color: white;">&times;</button>
                </div>
                <form method="POST" id="changePasswordForm">
                    <div class="modal-body">
                        <input type="hidden" name="account_id" id="modalAccountId">
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" id="modalUsername" readonly>
                        </div>
                        <div class="mb-3">
                            <label for="newPassword" class="form-label">New Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="newPassword" name="new_password" required>
                                <button type="button" class="btn btn-outline-secondary" onclick="togglePasswordVisibility('newPassword')">
                                    <i class="fas fa-eye" id="newPasswordIcon"></i>
                                </button>
                            </div>
                            <div class="password-strength" id="passwordStrength"></div>
                            <div class="form-text">Password must be at least 6 characters long.</div>
                        </div>
                        <div class="mb-3">
                            <label for="confirmPassword" class="form-label">Confirm Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="confirmPassword" name="confirm_password" required>
                                <button type="button" class="btn btn-outline-secondary" onclick="togglePasswordVisibility('confirmPassword')">
                                    <i class="fas fa-eye" id="confirmPasswordIcon"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <button type="submit" name="change_password" class="btn btn-primary">
                            <i class="fas fa-check"></i>
                            Change Password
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

            // Toggle submenu
            document.querySelectorAll(".has-submenu > a").forEach(link => {
                link.addEventListener("click", function(e) {
                    e.preventDefault();
                    this.parentElement.classList.toggle("open");
                });
            });
        });

        // Password visibility toggle
        function togglePasswordVisibility(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = document.getElementById(fieldId + 'Icon');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Password strength checker
        function checkPasswordStrength(password) {
            const strengthBar = document.getElementById('passwordStrength');
            
            if (password.length === 0) {
                strengthBar.className = 'password-strength';
                return;
            }
            
            let strength = 0;
            if (password.length >= 8) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            strengthBar.className = 'password-strength ';
            if (strength < 3) {
                strengthBar.classList.add('strength-weak');
            } else if (strength < 5) {
                strengthBar.classList.add('strength-medium');
            } else {
                strengthBar.classList.add('strength-strong');
            }
        }

        // Modal handling
        const modal = document.getElementById('changePasswordModal');
        const editModeBtn = document.getElementById('editModeBtn');
        const accountRows = document.querySelectorAll('.account-row');
        let editMode = false;
        
        // Edit mode toggle
        editModeBtn.addEventListener('click', function() {
            editMode = !editMode;
            
            if (editMode) {
                this.innerHTML = '<i class="fas fa-times"></i> Cancel';
                this.classList.remove('btn-success');
                this.classList.add('btn-secondary');
                accountRows.forEach(row => row.classList.add('editable'));
                
                // Show instruction message
                const instructionDiv = document.createElement('div');
                instructionDiv.id = 'editInstruction';
                instructionDiv.className = 'alert alert-success';
                instructionDiv.innerHTML = '<i class="fas fa-info-circle"></i> Click on any row to change the password for that account';
                document.querySelector('.card-body').insertBefore(instructionDiv, document.querySelector('.table-responsive'));
            } else {
                this.innerHTML = '<i class="fas fa-edit"></i> Edit Mode';
                this.classList.remove('btn-secondary');
                this.classList.add('btn-success');
                accountRows.forEach(row => row.classList.remove('editable'));
                
                // Remove instruction message
                const instruction = document.getElementById('editInstruction');
                if (instruction) instruction.remove();
            }
        });
        
        // Row click handler
        accountRows.forEach(row => {
            row.addEventListener('click', function() {
                if (!editMode) return;
                
                const accountId = this.getAttribute('data-account-id');
                const username = this.getAttribute('data-username');
                
                document.getElementById('modalAccountId').value = accountId;
                document.getElementById('modalUsername').value = username;
                
                // Reset form
                document.getElementById('newPassword').value = '';
                document.getElementById('confirmPassword').value = '';
                document.getElementById('passwordStrength').className = 'password-strength';
                
                modal.classList.add('show');
                
                // Exit edit mode
                editMode = false;
                editModeBtn.innerHTML = '<i class="fas fa-edit"></i> Edit Mode';
                editModeBtn.classList.remove('btn-secondary');
                editModeBtn.classList.add('btn-success');
                accountRows.forEach(r => r.classList.remove('editable'));
                const instruction = document.getElementById('editInstruction');
                if (instruction) instruction.remove();
            });
        });

        // Close modal handlers
        document.querySelectorAll('[data-dismiss="modal"]').forEach(btn => {
            btn.addEventListener('click', function() {
                modal.classList.remove('show');
            });
        });

        // Close modal when clicking outside
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                modal.classList.remove('show');
            }
        });

        // Password input handler
        document.getElementById('newPassword').addEventListener('input', function() {
            checkPasswordStrength(this.value);
        });

        // Form validation
        document.getElementById('changePasswordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return;
            }
            
            if (!confirm('Are you sure you want to change the password for this account?')) {
                e.preventDefault();
            }
        });

        // Enhanced logout confirmation
        const logoutLink = document.querySelector('a[href="logout.php"]');
        if (logoutLink) {
            logoutLink.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to logout?')) {
                    e.preventDefault();
                } else {
                    localStorage.clear();
                    sessionStorage.clear();
                }
            });
        }

        // Manage browser history for better navigation
        if (window.history && window.history.pushState) {
            window.history.pushState(null, null, window.location.href);
            
            window.addEventListener('popstate', function() {
                if (performance.navigation.type === 2) {
                    window.location.reload();
                }
            });
        }

        // Handle page visibility changes
        window.onpageshow = function(event) {
            if (event.persisted) {
                window.location.reload();
            }
        };

        // Auto-dismiss alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>
<?php $conn->close(); ?>