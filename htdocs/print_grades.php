<?php
session_start();
require 'db_connect.php';

// Check if user is logged in as either parent or student
if (!isset($_SESSION['account_id']) || ($_SESSION['role'] !== 'parent' && $_SESSION['role'] !== 'student')) {
    header("Location: index.php");
    exit();
}

$account_id = $_SESSION['account_id'];
$user_role = $_SESSION['role'];

// Get parameters from URL
$selected_student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : null;
$selected_grade_level = isset($_GET['grade_level']) ? intval($_GET['grade_level']) : null;
$selected_semester = isset($_GET['semester']) ? $_GET['semester'] : 'all';

// Handle student access
if ($user_role === 'student') {
    // For students, get their own student_id and grade level
    $student_sql = "SELECT student_id, year_level_id FROM tbl_students WHERE account_id = ?";
    $stmt = $conn->prepare($student_sql);
    $stmt->bind_param("i", $account_id);
    $stmt->execute();
    $student_result = $stmt->get_result();
    $student = $student_result->fetch_assoc();
    
    if (!$student) {
        die("Student record not found.");
    }
    
    $selected_student_id = $student['student_id'];
    $selected_grade_level = $student['year_level_id'];
    
} else {
    // For parents, verify that the student belongs to them
    $verify_sql = "
        SELECT ps.student_id 
        FROM tbl_parent_student ps
        JOIN tbl_parents p ON ps.parent_id = p.parent_id
        WHERE p.account_id = ? AND ps.student_id = ?
    ";
    $stmt = $conn->prepare($verify_sql);
    $stmt->bind_param("ii", $account_id, $selected_student_id);
    $stmt->execute();
    $verified = $stmt->get_result()->num_rows > 0;

    if (!$verified || !$selected_student_id || !$selected_grade_level) {
        die("Invalid request or unauthorized access.");
    }
}

// Fetch student information
$student_sql = "
    SELECT s.student_id, s.lrn, a.first_name, a.last_name, a.email,
           yl.level_name, sec.section_name
    FROM tbl_students s
    JOIN tbl_accounts a ON s.account_id = a.account_id
    JOIN tbl_yearlevels yl ON s.year_level_id = yl.year_level_id
    LEFT JOIN tbl_sections sec ON s.section_id = sec.section_id
    WHERE s.student_id = ?
";
$stmt = $conn->prepare($student_sql);
$stmt->bind_param("i", $selected_student_id);
$stmt->execute();
$student_result = $stmt->get_result();
$student = $student_result->fetch_assoc();

if (!$student) {
    die("Student not found.");
}

$student_name = $student['first_name'] . ' ' . $student['last_name'];

// Fetch user information for the header
if ($user_role === 'parent') {
    $user_sql = "SELECT a.first_name, a.last_name FROM tbl_accounts a WHERE a.account_id = ?";
    $stmt = $conn->prepare($user_sql);
    $stmt->bind_param("i", $account_id);
    $stmt->execute();
    $user_result = $stmt->get_result();
    $user = $user_result->fetch_assoc();
    $user_name = $user['first_name'] . ' ' . $user['last_name'];
    $user_type = "Parent/Guardian";
} else {
    // For students, we already have their name
    $user_name = $student_name;
    $user_type = "Student";
}

// Get grade level name
$level_name_sql = "SELECT level_name FROM tbl_yearlevels WHERE year_level_id = ?";
$stmt = $conn->prepare($level_name_sql);
$stmt->bind_param("i", $selected_grade_level);
$stmt->execute();
$level_result = $stmt->get_result();
$level_name = $level_result->fetch_assoc()['level_name'];

// Fetch grades data
$grades_data = [];
$semesters_available = [];

if ($selected_grade_level > 0) {
    // Check if grade_level and academic_year columns exist
    $check_columns_sql = "SHOW COLUMNS FROM tbl_grades LIKE 'grade_level'";
    $result = $conn->query($check_columns_sql);
    $grade_level_column_exists = $result->num_rows > 0;

    $check_columns_sql = "SHOW COLUMNS FROM tbl_grades LIKE 'academic_year'";
    $result = $conn->query($check_columns_sql);
    $academic_year_column_exists = $result->num_rows > 0;

    if ($grade_level_column_exists && $academic_year_column_exists) {
        // Get current academic year
        $current_year = date('Y');
        $current_month = date('n');
        if ($current_month >= 6) {
            $academic_year = $current_year . '-' . ($current_year + 1);
        } else {
            $academic_year = ($current_year - 1) . '-' . $current_year;
        }
        
        $grades_sql = "
            SELECT 
                s.subject_id,
                s.subject_name,
                s.semester,
                MAX(CASE WHEN g.grading_period = 'Q1' THEN g.grade END) AS q1,
                MAX(CASE WHEN g.grading_period = 'Q2' THEN g.grade END) AS q2,
                MAX(CASE WHEN g.grading_period = 'Q3' THEN g.grade END) AS q3,
                MAX(CASE WHEN g.grading_period = 'Q4' THEN g.grade END) AS q4,
                MAX(CASE WHEN g.grading_period = 'Midterm' THEN g.grade END) AS midterm,
                MAX(CASE WHEN g.grading_period = 'Final' THEN g.grade END) AS final,
                MAX(g.remarks) AS remarks,
                MAX(CONCAT(COALESCE(a.first_name,''),' ',COALESCE(a.last_name,''))) AS teacher_name,
                MAX(g.date_recorded) AS date_recorded
            FROM tbl_grades g
            JOIN tbl_subjects s ON g.subject_id = s.subject_id
            LEFT JOIN tbl_accounts a ON g.teacher_account_id = a.account_id
            WHERE g.student_id = ? AND g.grade_level = ? AND g.academic_year = ?
            GROUP BY s.subject_id, s.subject_name, s.semester
            ORDER BY s.semester, s.subject_name ASC
        ";
        
        $stmt = $conn->prepare($grades_sql);
        $stmt->bind_param("iis", $selected_student_id, $selected_grade_level, $academic_year);
    } else {
        // Fallback to the original query
        $grades_sql = "
            SELECT 
                s.subject_id,
                s.subject_name,
                s.semester,
                MAX(CASE WHEN g.grading_period = 'Q1' THEN g.grade END) AS q1,
                MAX(CASE WHEN g.grading_period = 'Q2' THEN g.grade END) AS q2,
                MAX(CASE WHEN g.grading_period = 'Q3' THEN g.grade END) AS q3,
                MAX(CASE WHEN g.grading_period = 'Q4' THEN g.grade END) AS q4,
                MAX(CASE WHEN g.grading_period = 'Midterm' THEN g.grade END) AS midterm,
                MAX(CASE WHEN g.grading_period = 'Final' THEN g.grade END) AS final,
                MAX(g.remarks) AS remarks,
                MAX(CONCAT(COALESCE(a.first_name,''),' ',COALESCE(a.last_name,''))) AS teacher_name,
                MAX(g.date_recorded) AS date_recorded
            FROM tbl_grades g
            JOIN tbl_subjects s ON g.subject_id = s.subject_id
            LEFT JOIN tbl_accounts a ON g.teacher_account_id = a.account_id
            WHERE g.student_id = ? AND s.year_level_id = ?
            GROUP BY s.subject_id, s.subject_name, s.semester
            ORDER BY s.semester, s.subject_name ASC
        ";
        
        $stmt = $conn->prepare($grades_sql);
        $stmt->bind_param("ii", $selected_student_id, $selected_grade_level);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $grades_data[] = $row;
        if ($row['semester'] && !in_array($row['semester'], $semesters_available)) {
            $semesters_available[] = $row['semester'];
        }
    }
}

// Group by semester and filter by selected semester
$grouped_by_semester = [];
foreach ($grades_data as $grade) {
    $semester = $grade['semester'] ?: 'Full Year';
    
    // Apply semester filter
    if ($selected_semester !== 'all' && $semester !== $selected_semester) {
        continue;
    }
    
    $grouped_by_semester[$semester][] = $grade;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Grades - <?= htmlspecialchars($student_name) ?></title>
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
            font-weight: 600;
            background: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-body {
            padding: 20px;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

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
            background-color: #17a08c;
            border-color: #17a08c;
        }

        /* Print-specific styles */
        @media print {
            .no-print {
                display: none !important;
            }
            
            .app-header, .welcome-banner, .action-buttons {
                display: none !important;
            }
            
            body {
                margin: 0;
                padding: 20px;
                font-size: 12px;
                background: white;
            }
            
            .card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
            
            .grades-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 11px;
                page-break-inside: avoid;
            }
            
            .grades-table th, .grades-table td {
                border: 1px solid #000;
                padding: 6px 4px;
                text-align: center;
            }
            
            .grades-table th {
                background: #f8f9fa !important;
                color: #000 !important;
                font-weight: bold;
            }
            
            .subject-name {
                text-align: left;
                font-weight: bold;
                min-width: 200px;
            }
            
            .semester-section {
                margin-bottom: 30px;
                page-break-inside: avoid;
            }
            
            .semester-title {
                background: #e9ecef;
                padding: 8px;
                font-weight: bold;
                text-align: center;
                margin-bottom: 10px;
                border: 1px solid #000;
            }
            
            .final-grade {
                background: #e3f2fd;
                font-weight: bold;
            }
            
            .passed { 
                color: #28a745; 
                font-weight: bold; 
            }
            .failed { 
                color: #dc3545; 
                font-weight: bold; 
            }
        }

        /* Screen styles */
        @media screen {
            .print-container {
                max-width: 1000px;
                margin: 0 auto;
                background: white;
                padding: 30px;
                box-shadow: 0 0 20px rgba(0,0,0,0.1);
                border-radius: 10px;
            }
            
            .grades-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 14px;
                margin-bottom: 20px;
            }
            
            .grades-table th, .grades-table td {
                border: 1px solid #dee2e6;
                padding: 10px 8px;
                text-align: center;
            }
            
            .grades-table th {
                background: #007bff;
                color: white;
                font-weight: bold;
            }
            
            .subject-name {
                text-align: left;
                font-weight: bold;
                background: #f8f9fa;
                min-width: 200px;
            }
            
            .semester-section {
                margin-bottom: 40px;
            }
            
            .semester-title {
                background: #17a2b8;
                color: white;
                padding: 12px;
                font-weight: bold;
                text-align: center;
                margin-bottom: 15px;
                border-radius: 5px;
            }
            
            .final-grade {
                background: #e3f2fd;
                font-weight: bold;
            }
            
            .passed { 
                color: #28a745; 
                font-weight: bold; 
            }
            .failed { 
                color: #dc3545; 
                font-weight: bold; 
            }
        }
        
        .school-header {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .school-name {
            font-size: 24px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .school-address {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }
        
        .report-title {
            text-align: center;
            font-size: 20px;
            font-weight: bold;
            margin: 20px 0;
            text-transform: uppercase;
        }
        
        .student-info {
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        
        .info-label {
            font-weight: bold;
            min-width: 150px;
        }
        
        .summary-row {
            background: #e9ecef !important;
            font-weight: bold;
        }

        /* Responsive Design - Tablet */
        @media (min-width: 768px) {
            .welcome-text h1 {
                font-size: 2rem;
            }
            
            .welcome-icon {
                font-size: 4rem;
            }
        }

        /* Responsive Design - Desktop */
        @media (min-width: 992px) {
            .action-buttons {
                justify-content: flex-start;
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
            
            .info-row {
                flex-direction: column;
            }
            
            .info-label {
                min-width: auto;
                margin-bottom: 5px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-buttons .btn {
                width: 100%;
                margin-bottom: 10px;
            }
            
            th, td {
                padding: 8px 4px;
                font-size: 12px;
            }
        }

        /* Touch Device Optimizations */
        @media (hover: none) and (pointer: coarse) {
            .card:hover {
                transform: none;
            }
            
            button, .btn {
                min-height: 44px;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Mobile Header -->
        <header class="app-header no-print">
            <div class="header-left">
                <button class="mobile-menu-btn" onclick="window.close()">
                    <i class="fas fa-arrow-left"></i>
                </button>
                <div class="logo">EduTrack</div>
            </div>
            <div class="user-info-mobile">
                <div class="user-avatar"><?= substr($user_name, 0, 1) ?></div>
                <div class="user-name"><?= htmlspecialchars(explode(" ", $user_name)[0]) ?></div>
            </div>
        </header>

        <!-- Main Content -->
        <div class="content-area">
            <!-- Welcome Banner -->
            

            <!-- Action Buttons -->
            <div class="action-buttons no-print">
                <button class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print Report
                </button>
                <button class="btn btn-success" onclick="downloadAsPDF()">
                    <i class="fas fa-download"></i> Download PDF
                </button>
                <button class="btn btn-secondary" onclick="window.close()">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>

            <div class="print-container">
                <!-- School Header -->
                <div class="school-header">
                    <div class="school-name">EDUTRACK LEARNING ACADEMY</div>
                    <div class="school-address">123 Education Street, Learning City, 1000</div>
                    <div class="school-address">Tel: (02) 1234-5678 | Email: info@edutrack.edu</div>
                </div>
                
                <!-- Report Title -->
                <div class="report-title">Student Progress Report Card</div>
                
                <!-- Student Information -->
                <div class="student-info">
                    <div class="info-row">
                        <div>
                            <span class="info-label">Student Name:</span>
                            <?= htmlspecialchars(strtoupper($student['last_name'] . ', ' . $student['first_name'])) ?>
                        </div>
                        <div>
                            <span class="info-label">LRN:</span>
                            <?= htmlspecialchars($student['lrn'] ?? 'N/A') ?>
                        </div>
                    </div>
                    <div class="info-row">
                        <div>
                            <span class="info-label">Grade Level:</span>
                            <?= htmlspecialchars($level_name) ?>
                        </div>
                        <div>
                            <span class="info-label">Section:</span>
                            <?= htmlspecialchars($student['section_name'] ?? 'N/A') ?>
                        </div>
                    </div>
                    <div class="info-row">
                        <div>
                            <span class="info-label">School Year:</span>
                            <?= date('Y') . '-' . (date('Y') + 1) ?>
                        </div>
                        <div>
                            <span class="info-label">Date Printed:</span>
                            <?= date('F j, Y') ?>
                        </div>
                    </div>
                    <div class="info-row">
                        <div>
                            <span class="info-label">Printed By:</span>
                            <?= htmlspecialchars($user_name) ?> (<?= $user_type ?>)
                        </div>
                    </div>
                </div>

                <!-- Grades Display -->
                <?php if (!empty($grouped_by_semester)): ?>
                    <?php foreach ($grouped_by_semester as $semester => $semester_grades): ?>
                        <div class="semester-section">
                            <?php if (count($grouped_by_semester) > 1): ?>
                                <div class="semester-title">
                                    <?= htmlspecialchars($semester) ?> GRADING PERIOD
                                </div>
                            <?php endif; ?>
                            
                            <table class="grades-table">
                                <thead>
                                    <tr>
                                        <th rowspan="2">LEARNING AREAS</th>
                                        <th colspan="4">QUARTERLY GRADES</th>
                                        <th rowspan="2">FINAL GRADE</th>
                                        <th rowspan="2">REMARKS</th>
                                    </tr>
                                    <tr>
                                        <th>1</th>
                                        <th>2</th>
                                        <th>3</th>
                                        <th>4</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $total_final_grade = 0;
                                    $subjects_count = 0;
                                    ?>
                                    
                                    <?php foreach ($semester_grades as $grade): ?>
                                        <?php
                                        // Calculate final grade
                                        $grades_array = array_filter([
                                            $grade['q1'], $grade['q2'], $grade['q3'], $grade['q4']
                                        ], function($v) { 
                                            return $v !== null && $v !== '' && is_numeric($v); 
                                        });
                                        
                                        $quarter_avg = !empty($grades_array) ? array_sum($grades_array) / count($grades_array) : null;
                                        $final_grade = $grade['final'] ?? $quarter_avg;
                                        $final_grade = $final_grade !== null ? round($final_grade, 2) : '';
                                        
                                        $remarks = '';
                                        if ($final_grade !== '') {
                                            $remarks = ($final_grade >= 75) ? 'PASSED' : 'FAILED';
                                            $total_final_grade += $final_grade;
                                            $subjects_count++;
                                        }
                                        ?>
                                        <tr>
                                            <td class="subject-name">
                                                <?= htmlspecialchars($grade['subject_name']) ?>
                                            </td>
                                            <td><?= htmlspecialchars($grade['q1'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($grade['q2'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($grade['q3'] ?? '') ?></td>
                                            <td><?= htmlspecialchars($grade['q4'] ?? '') ?></td>
                                            <td class="final-grade"><?= $final_grade ?></td>
                                            <td class="<?= $remarks === 'PASSED' ? 'passed' : 'failed' ?>">
                                                <?= $remarks ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    
                                    <!-- Summary Row -->
                                    <?php if ($subjects_count > 0): ?>
                                    <tr class="summary-row">
                                        <td class="subject-name">GENERAL AVERAGE</td>
                                        <td colspan="4"></td>
                                        <td class="final-grade">
                                            <?= round($total_final_grade / $subjects_count, 2) ?>
                                        </td>
                                        <td class="<?= ($total_final_grade / $subjects_count) >= 75 ? 'passed' : 'failed' ?>">
                                            <?= ($total_final_grade / $subjects_count) >= 75 ? 'PASSED' : 'FAILED' ?>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="alert alert-info text-center">
                        <h5>No grade records found</h5>
                        <p>No grades available for the selected criteria.</p>
                    </div>
                <?php endif; ?>
                
                <!-- Footer with signatures -->
                <div style="margin-top: 50px;">
                    <div class="row">
                        <div class="col-md-4 text-center">
                            <div style="border-top: 1px solid #000; width: 200px; margin: 0 auto; padding-top: 5px;">
                                Class Adviser
                            </div>
                        </div>
                        <div class="col-md-4 text-center">
                            <div style="border-top: 1px solid #000; width: 200px; margin: 0 auto; padding-top: 5px;">
                                Principal
                            </div>
                        </div>
                        <div class="col-md-4 text-center">
                            <div style="border-top: 1px solid #000; width: 200px; margin: 0 auto; padding-top: 5px;">
                                Parent/Guardian
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Grading Legend -->
                <div style="margin-top: 30px; font-size: 11px; color: #666;">
                    <strong>Grading Legend:</strong> 
                    Quarterly Grades: 1-100 | Passing Grade: 75 and above |
                    Final Grade: Average of Quarterly Grades
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
        // Function to download as PDF
        function downloadAsPDF() {
            const { jsPDF } = window.jspdf;
            const element = document.querySelector('.print-container');
            
            html2canvas(element, {
                scale: 2,
                useCORS: true,
                logging: false
            }).then(canvas => {
                const imgData = canvas.toDataURL('image/png');
                const pdf = new jsPDF('p', 'mm', 'a4');
                const imgWidth = 210;
                const pageHeight = 295;
                const imgHeight = canvas.height * imgWidth / canvas.width;
                let heightLeft = imgHeight;
                let position = 0;

                pdf.addImage(imgData, 'PNG', 0, position, imgWidth, imgHeight);
                heightLeft -= pageHeight;

                while (heightLeft >= 0) {
                    position = heightLeft - imgHeight;
                    pdf.addPage();
                    pdf.addImage(imgData, 'PNG', 0, position, imgWidth, imgHeight);
                    heightLeft -= pageHeight;
                }

                pdf.save('Grade-Report-<?= htmlspecialchars($student_name) ?>.pdf');
            });
        }

        // Auto-print when page loads (optional)
        window.addEventListener('load', function() {
            // Uncomment the line below if you want to auto-print when the page opens
            // window.print();
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>