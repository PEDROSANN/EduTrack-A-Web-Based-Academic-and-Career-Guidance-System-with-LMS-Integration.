<?php
session_start();
require 'db_connect.php';

// Strand definitions - All SHS strands in the Philippines
$strands = [
    "STEM" => 0,
    "ABM" => 0,
    "HUMSS" => 0,
    "TVL" => 0,
    "GAS" => 0,
    "SPORTS" => 0,
    "ARTS AND DESIGN" => 0
];

// Validated questions based on RIASEC career theory and DepEd guidelines
$questions = [
    "Your preferred learning style is:" => [
        "Hands-on experimentation and labs" => "STEM",
        "Case studies and financial simulations" => "ABM",
        "Group discussions and debates" => "HUMSS",
        "Practical demonstrations and workshops" => "TVL",
        "Exploring various academic disciplines" => "GAS",
        "Physical activities and movement-based learning" => "SPORTS",
        "Creative expression and artistic projects" => "ARTS AND DESIGN"
    ],
    "In group projects, you typically:" => [
        "Design technical solutions" => "STEM",
        "Manage budgets and resources" => "ABM",
        "Facilitate discussions and mediate" => "HUMSS",
        "Build/prototype physical components" => "TVL",
        "Research and gather information from multiple sources" => "GAS",
        "Lead physical activities or coordinate team movements" => "SPORTS",
        "Create visual materials or artistic elements" => "ARTS AND DESIGN"
    ],
    "Your ideal work environment:" => [
        "Research lab or engineering firm" => "STEM",
        "Corporate office or bank" => "ABM",
        "Community center or media agency" => "HUMSS",
        "Workshop or industrial site" => "TVL",
        "Academic institution or research center" => "GAS",
        "Sports facility or athletic center" => "SPORTS",
        "Studio or gallery" => "ARTS AND DESIGN"
    ],
    "Which task excites you most?" => [
        "Solving complex equations" => "STEM",
        "Developing business strategies" => "ABM",
        "Analyzing social issues" => "HUMSS",
        "Repairing mechanical systems" => "TVL",
        "Writing research papers on various topics" => "GAS",
        "Training for physical competitions" => "SPORTS",
        "Creating original artwork" => "ARTS AND DESIGN"
    ],
    "Your strongest skill set:" => [
        "Quantitative analysis" => "STEM",
        "Financial planning" => "ABM",
        "Verbal communication" => "HUMSS",
        "Technical craftsmanship" => "TVL",
        "Critical thinking across disciplines" => "GAS",
        "Physical coordination and teamwork" => "SPORTS",
        "Creative imagination and aesthetic sense" => "ARTS AND DESIGN"
    ],
    "When facing a problem, you usually:" => [
        "Analyze data and find logical solutions" => "STEM",
        "Consider cost-benefit and practical implications" => "ABM",
        "Discuss with others to understand perspectives" => "HUMSS",
        "Try hands-on approaches to fix it" => "TVL",
        "Research multiple approaches before deciding" => "GAS",
        "Use physical intuition and quick reflexes" => "SPORTS",
        "Visualize creative solutions and alternatives" => "ARTS AND DESIGN"
    ],
    "Your favorite type of project would be:" => [
        "Science fair experiment or coding challenge" => "STEM",
        "Business plan development" => "ABM",
        "Social awareness campaign" => "HUMSS",
        "Building functional equipment or products" => "TVL",
        "Interdisciplinary research paper" => "GAS",
        "Sports tournament organization" => "SPORTS",
        "Art exhibition or performance preparation" => "ARTS AND DESIGN"
    ],
    "In your free time, you prefer to:" => [
        "Read science magazines or solve puzzles" => "STEM",
        "Follow stock markets or business news" => "ABM",
        "Join community activities or book clubs" => "HUMSS",
        "Fix gadgets or build things" => "TVL",
        "Explore various academic topics online" => "GAS",
        "Practice sports or physical activities" => "SPORTS",
        "Draw, paint, or visit museums" => "ARTS AND DESIGN"
    ],
    "Your dream career involves:" => [
        "Innovating technology or scientific discovery" => "STEM",
        "Leading a successful company" => "ABM",
        "Making positive social change" => "HUMSS",
        "Mastering a technical trade" => "TVL",
        "Teaching multiple subjects" => "GAS",
        "Competing professionally in sports" => "SPORTS",
        "Expressing ideas through artistic mediums" => "ARTS AND DESIGN"
    ],
    "What describes your personality best?" => [
        "Analytical and inquisitive" => "STEM",
        "Strategic and results-oriented" => "ABM",
        "Empathetic and communicative" => "HUMSS",
        "Practical and hands-on" => "TVL",
        "Adaptable and curious" => "GAS",
        "Energetic and disciplined" => "SPORTS",
        "Imaginative and expressive" => "ARTS AND DESIGN"
    ]
];

// CHED-aligned college programs (Philippine-specific)
$courses = [
    "STEM" => ["Computer Engineering", "Medical Technology", "Aeronautical Engineering", "Pharmacy", "Applied Physics", "Data Science", "Biotechnology"],
    "ABM" => ["Accountancy", "Financial Management", "Business Economics", "Banking and Finance", "Real Estate Management", "Marketing", "Entrepreneurship"],
    "HUMSS" => ["Journalism", "Community Development", "International Studies", "Filipino", "Anthropology", "Political Science", "Psychology"],
    "TVL" => ["Industrial Technology", "Food Technology", "Electronics Engineering", "Furniture Design", "Tourism Management", "Hospitality Management", "Automotive Technology"],
    "GAS" => ["Multidisciplinary Studies", "Liberal Arts", "Education", "Communication", "Pre-Law", "Pre-Med", "Social Sciences"],
    "SPORTS" => ["Sports Science", "Physical Education", "Sports Management", "Athletic Training", "Recreation Management", "Coaching", "Kinesiology"],
    "ARTS AND DESIGN" => ["Fine Arts", "Multimedia Arts", "Industrial Design", "Fashion Design", "Theater Arts", "Music", "Architecture"]
];

$strand_descriptions = [
    "STEM" => "Science, Technology, Engineering, and Mathematics - Focuses on advanced sciences, technology, and mathematical applications",
    "ABM" => "Accountancy, Business, and Management - Prepares for careers in business management, entrepreneurship, and accountancy",
    "HUMSS" => "Humanities and Social Sciences - Develops critical thinking for social sciences, humanities, and communication fields",
    "TVL" => "Technical-Vocational-Livelihood - Provides technical-vocational proficiency for industry-ready skills",
    "GAS" => "General Academic Strand - Offers a broad range of academic tracks for students undecided on specific career paths",
    "SPORTS" => "Sports Track - Focuses on physical education, sports leadership, and fitness applications",
    "ARTS AND DESIGN" => "Arts and Design Track - Develops creative expression and technical skills in various art forms"
];

// Initialize variables
$top_strand = "";
$form_submitted = false;
$all_questions_answered = true;

// Process form submission for anonymous users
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
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack - Career Path Assessment (Guest Access)</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');

:root {
    --primary: #6366f1;
    --primary-dark: #4f46e5;
    --primary-light: #818cf8;
    --secondary: #10b981;
    --accent: #f59e0b;
    --danger: #ef4444;
    --success: #22c55e;
    --warning: #f59e0b;
    --info: #3b82f6;
    
    --bg-primary: #ffffff;
    --bg-secondary: #f8fafc;
    --bg-tertiary: #f1f5f9;
    
    --text-primary: #0f172a;
    --text-secondary: #475569;
    --text-tertiary: #94a3b8;
    
    --border-color: #e2e8f0;
    --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
    --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
    
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 16px;
    --radius-xl: 20px;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', sans-serif;
    background: #ffffff;
    color: var(--text-primary);
    min-height: 100vh;
    line-height: 1.6;
}

/* Navbar */
.navbar {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    box-shadow: var(--shadow-md);
    padding: 1rem 0;
    border-bottom: 1px solid rgba(99, 102, 241, 0.1);
}

.navbar-brand {
    font-weight: 700;
    font-size: 1.5rem;
    color: var(--primary) !important;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.navbar-brand i {
    font-size: 1.8rem;
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.nav-link {
    color: var(--text-secondary) !important;
    font-weight: 500;
    padding: 0.5rem 1rem !important;
    border-radius: var(--radius-sm);
    transition: all 0.3s ease;
}

.nav-link:hover {
    color: var(--primary) !important;
    background: rgba(99, 102, 241, 0.1);
}

/* Container */
.main-container {
    padding: 2rem 0 4rem 0;
    background: #ffffff;
}

/* Guest Banner */
.guest-banner {
    background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
    border: 2px solid #f59e0b;
    border-radius: var(--radius-lg);
    padding: 1.5rem;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-md);
    position: relative;
    overflow: hidden;
}

.guest-banner::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -10%;
    width: 200px;
    height: 200px;
    background: radial-gradient(circle, rgba(245, 158, 11, 0.2) 0%, transparent 70%);
    border-radius: 50%;
}

.guest-banner h4 {
    color: #92400e;
    font-weight: 700;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.guest-banner p {
    color: #78350f;
    margin-bottom: 0;
}

.guest-banner a {
    color: #92400e;
    font-weight: 700;
    text-decoration: none;
    border-bottom: 2px solid #92400e;
    transition: all 0.3s ease;
}

.guest-banner a:hover {
    color: #78350f;
    border-bottom-color: #78350f;
}

/* Card */
.card {
    border: 1px solid var(--border-color);
    border-radius: var(--radius-xl);
    box-shadow: var(--shadow-xl);
    background: var(--bg-primary);
    margin-bottom: 2rem;
    overflow: hidden;
    transition: all 0.3s ease;
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
}

.card-header {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: white;
    border-bottom: none;
    padding: 2rem;
    text-align: center;
}

.card-header h3 {
    font-weight: 700;
    font-size: 1.75rem;
    margin: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
}

.card-body {
    padding: 2.5rem;
    background: #ffffff;
}

/* Question Cards */
.question-card {
    background: var(--bg-secondary);
    border: 2px solid var(--border-color);
    border-radius: var(--radius-lg);
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.question-card::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 5px;
    background: linear-gradient(180deg, var(--primary), var(--primary-light));
    transition: width 0.3s ease;
}

.question-card:hover {
    border-color: var(--primary-light);
    background: white;
    box-shadow: var(--shadow-md);
}

.question-card:hover::before {
    width: 8px;
}

.card-title {
    color: var(--text-primary);
    font-weight: 600;
    font-size: 1.125rem;
    margin-bottom: 1.25rem;
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.badge {
    padding: 0.5rem 0.75rem;
    font-weight: 600;
    border-radius: var(--radius-sm);
}

.badge.bg-primary {
    background: linear-gradient(135deg, var(--primary), var(--primary-light)) !important;
}

/* Form Controls */
.form-check {
    padding: 1rem;
    margin-bottom: 0.75rem;
    background: white;
    border: 2px solid var(--border-color);
    border-radius: var(--radius-md);
    transition: all 0.3s ease;
    cursor: pointer;
}

.form-check:hover {
    border-color: var(--primary-light);
    background: rgba(99, 102, 241, 0.05);
    transform: translateX(4px);
}

.form-check-input {
    width: 1.25rem;
    height: 1.25rem;
    margin-top: 0.125rem;
    cursor: pointer;
    border: 2px solid var(--border-color);
}

.form-check-input:checked {
    background-color: var(--primary);
    border-color: var(--primary);
}

.form-check-input:focus {
    border-color: var(--primary-light);
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
}

.form-check-label {
    color: var(--text-secondary);
    font-weight: 500;
    cursor: pointer;
    margin-left: 0.5rem;
    flex: 1;
}

/* Buttons */
.btn {
    font-weight: 600;
    padding: 0.875rem 2rem;
    border-radius: var(--radius-md);
    border: none;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    justify-content: center;
}

.btn-primary {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: white;
    box-shadow: 0 4px 14px 0 rgba(99, 102, 241, 0.4);
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px 0 rgba(99, 102, 241, 0.5);
    background: linear-gradient(135deg, var(--primary-dark), var(--primary));
}

.btn-success {
    background: linear-gradient(135deg, var(--success), #16a34a);
    color: white;
    box-shadow: 0 4px 14px 0 rgba(34, 197, 94, 0.4);
}

.btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px 0 rgba(34, 197, 94, 0.5);
}

.btn-lg {
    padding: 1.125rem 2.5rem;
    font-size: 1.125rem;
}

/* Result Card */
.result-card {
    background: linear-gradient(135deg, #fafafa 0%, #ffffff 100%);
}

/* Strand Badge */
.strand-badge {
    padding: 2rem;
    border-radius: var(--radius-xl);
    font-size: 1.75rem;
    font-weight: 800;
    text-align: center;
    margin-bottom: 2rem;
    box-shadow: var(--shadow-lg);
    position: relative;
    overflow: hidden;
}

.strand-badge::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.3) 0%, transparent 70%);
    animation: shimmer 3s infinite;
}

@keyframes shimmer {
    0%, 100% { transform: translate(-50%, -50%) scale(1); opacity: 0; }
    50% { transform: translate(-50%, -50%) scale(1.5); opacity: 1; }
}

.stem-badge {
    background: linear-gradient(135deg, #dbeafe 0%, #93c5fd 100%);
    color: #1e40af;
    border: 3px solid #3b82f6;
}

.abm-badge {
    background: linear-gradient(135deg, #d1fae5 0%, #6ee7b7 100%);
    color: #065f46;
    border: 3px solid #10b981;
}

.humss-badge {
    background: linear-gradient(135deg, #fae8ff 0%, #e9d5ff 100%);
    color: #6b21a8;
    border: 3px solid #a855f7;
}

.tvl-badge {
    background: linear-gradient(135deg, #fed7aa 0%, #fdba74 100%);
    color: #9a3412;
    border: 3px solid #f97316;
}

.gas-badge {
    background: linear-gradient(135deg, #cffafe 0%, #67e8f9 100%);
    color: #164e63;
    border: 3px solid #06b6d4;
}

.sports-badge {
    background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%);
    color: #991b1b;
    border: 3px solid #ef4444;
}

.arts-badge {
    background: linear-gradient(135deg, #fbcfe8 0%, #f9a8d4 100%);
    color: #831843;
    border: 3px solid #ec4899;
}

/* Alert */
.alert {
    border-radius: var(--radius-lg);
    border: none;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: var(--shadow-sm);
}

.alert-info {
    background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
    color: #1e40af;
    border-left: 5px solid #3b82f6;
}

.alert h5 {
    font-weight: 700;
    margin-bottom: 0.75rem;
}

/* Course Items */
.course-item {
    padding: 1.25rem 1.5rem;
    margin-bottom: 1rem;
    background: linear-gradient(135deg, #f8fafc 0%, #ffffff 100%);
    border: 2px solid var(--border-color);
    border-radius: var(--radius-md);
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-weight: 500;
    color: var(--text-primary);
}

.course-item:hover {
    border-color: var(--primary);
    background: rgba(99, 102, 241, 0.05);
    transform: translateX(8px);
    box-shadow: var(--shadow-md);
}

.course-item i {
    color: var(--primary);
    font-size: 1.25rem;
}

/* Table */
.table {
    border-radius: var(--radius-lg);
    overflow: hidden;
    box-shadow: var(--shadow-sm);
}

.table thead {
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: white;
}

.table thead th {
    font-weight: 600;
    padding: 1rem;
    border: none;
}

.table tbody tr {
    transition: all 0.3s ease;
}

.table tbody tr:hover {
    background: rgba(99, 102, 241, 0.05);
}

.table tbody td {
    padding: 1rem;
    vertical-align: middle;
}

.table-success {
    background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%) !important;
}

/* Score Bar */
.score-bar {
    height: 10px;
    border-radius: 5px;
    background: linear-gradient(90deg, var(--primary), var(--primary-light));
    transition: width 0.6s ease;
    box-shadow: 0 2px 4px rgba(99, 102, 241, 0.3);
}

/* Login Prompt */
.login-prompt {
    background: linear-gradient(135deg, #fafafa 0%, #f5f5f5 100%);
    border: 3px dashed var(--primary);
    border-radius: var(--radius-xl);
    padding: 2.5rem;
    text-align: center;
    margin-top: 2rem;
    box-shadow: var(--shadow-md);
}

.login-prompt h5 {
    color: var(--primary);
    font-weight: 700;
    margin-bottom: 1rem;
}

.login-prompt ul {
    text-align: left;
    display: inline-block;
    margin: 1.5rem 0;
}

.login-prompt li {
    color: var(--text-secondary);
    font-weight: 500;
    padding: 0.5rem 0;
}

.login-prompt li i {
    color: var(--success);
}

/* Error Message */
.error-message {
    background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
    color: #991b1b;
    padding: 1.25rem;
    border-radius: var(--radius-lg);
    margin-bottom: 1.5rem;
    border-left: 5px solid var(--danger);
    box-shadow: var(--shadow-sm);
    font-weight: 500;
}

/* Lead Text */
.lead {
    font-size: 1.125rem;
    color: var(--text-secondary);
    font-weight: 400;
}

/* Footer */
footer {
    background: rgba(15, 23, 42, 0.9);
    color: white;
    padding: 2rem 0;
    margin-top: 4rem;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
}

/* Responsive */
@media (max-width: 768px) {
    .card-body {
        padding: 1.5rem;
    }
    
    .strand-badge {
        font-size: 1.5rem;
        padding: 1.5rem;
    }
    
    .question-card {
        padding: 1rem;
    }
    
    .btn-lg {
        padding: 1rem 1.5rem;
        font-size: 1rem;
    }
}

/* Smooth Scroll */
html {
    scroll-behavior: smooth;
}

/* Progress Indicator */
.progress-bar-custom {
    position: fixed;
    top: 0;
    left: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--primary), var(--primary-light));
    z-index: 9999;
    transition: width 0.3s ease;
}
</style>
</head>
<body>
    <!-- Progress Bar -->
    <div class="progress-bar-custom" id="progressBar" style="width: 0%"></div>

    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-graduation-cap"></i>
                <span>EduTrack</span>
            </a>
            <div class="navbar-nav ms-auto">
                <a href="index.php" class="nav-link">
                    <i class="fas fa-sign-in-alt me-1"></i> Login to Save Results
                </a>
            </div>
        </div>
    </nav>

    <div class="container main-container">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <!-- Guest Banner -->
                <div class="guest-banner">
                    <h4><i class="fas fa-user-clock"></i> Guest Access Mode</h4>
                    <p>You're taking this assessment as a guest. Your results will not be saved. <a href="index.php">Login</a> to save your results and track your progress!</p>
                </div>

                <?php if ($form_submitted && !$all_questions_answered): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Please answer all questions before submitting.</strong>
                    </div>
                <?php endif; ?>

                <?php if ($form_submitted && $all_questions_answered): ?>
                    <!-- Results Display -->
                    <div class="card result-card">
                        <div class="card-header">
                            <h3><i class="fas fa-clipboard-check"></i> Your Career Assessment Results</h3>
                        </div>
                        <div class="card-body">
                            <?php 
                            $badge_class = strtolower(str_replace(' ', '-', $top_strand)) . '-badge';
                            echo "<div class='strand-badge $badge_class'>";
                            echo "<i class='fas fa-award me-2'></i>Recommended Strand: $top_strand";
                            echo "</div>";
                            ?>
                            
                            <div class="alert alert-info">
                                <h5><i class="fas fa-info-circle me-2"></i>About <?= $top_strand ?>:</h5>
                                <p class="mb-0"><?= $strand_descriptions[$top_strand] ?></p>
                            </div>
                            
                            <h4 class="mt-4"><i class="fas fa-graduation-cap me-2"></i>Suggested College Programs:</h4>
                            <div class="row mt-3">
                                <?php foreach ($courses[$top_strand] as $course): ?>
                                    <div class="col-md-6 mb-3">
                                        <div class="course-item">
                                            <i class="fas fa-book me-2"></i><?= $course ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="mt-4">
                                <h4><i class="fas fa-chart-bar me-2"></i>Your Strand Scores:</h4>
                                <div class="table-responsive mt-3">
                                    <table class="table table-hover">
                                        <thead class="table-dark">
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
                                                            <span class="badge bg-success ms-2">Top Match</span>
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
                            
                            <!-- Login Prompt -->
                            <div class="login-prompt mt-4">
                                <h5><i class="fas fa-user-plus me-2"></i>Want to save your results?</h5>
                                <p class="mb-3">Create an account to track your progress, view your test history, and access personalized recommendations!</p>
                                <div class="d-grid gap-2 d-md-flex justify-content-md-center">
                                    <a href="index.php" class="btn btn-success btn-lg">
                                        <i class="fas fa-sign-in-alt me-2"></i>Login / Register
                                    </a>
                                    <a href="<?= $_SERVER['PHP_SELF'] ?>" class="btn btn-primary btn-lg">
                                        <i class="fas fa-redo me-2"></i>Retake Assessment
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Assessment Form -->
                    <div class="card">
                        <div class="card-header">
                            <h3><i class="fas fa-clipboard-list"></i> Career Path Assessment - Guest Mode</h3>
                        </div>
                        <div class="card-body">
                            <p class="lead text-center">Answer all questions honestly to get accurate results.</p>
                            
                            <form method="POST" class="mt-4">
                                <?php $question_num = 1; ?>
                                <?php foreach ($questions as $question => $options): ?>
                                    <div class="card question-card">
                                        <div class="card-body">
                                            <h5 class="card-title">
                                                <span class="badge bg-primary me-2"><?= $question_num ?></span>
                                                <?= $question ?>
                                            </h5>
                                            <div class="form-group">
                                                <?php foreach ($options as $option => $strand): ?>
                                                    <div class="form-check mb-3">
                                                        <input class="form-check-input" type="radio" 
                                                               name="<?= md5($question) ?>" 
                                                               id="<?= md5($question.$option) ?>" 
                                                               value="<?= $strand ?>" 
                                                               <?= ($form_submitted && isset($_POST[md5($question)]) && $_POST[md5($question)] == $strand) ? 'checked' : '' ?>>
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
                                
                                <div class="d-grid gap-2 mt-4">
                                    <button type="submit" name="submit_assessment" class="btn btn-primary btn-lg">
                                        <i class="fas fa-paper-plane me-2"></i>Submit Assessment (Guest Mode)
                                    </button>
                                </div>
                            </form>
                            
                            <div class="login-prompt mt-4">
                                <h5><i class="fas fa-star me-2"></i>Benefits of Having an Account:</h5>
                                <ul class="list-unstyled">
                                    <li><i class="fas fa-check text-success me-2"></i>Save your assessment results</li>
                                    <li><i class="fas fa-check text-success me-2"></i>Track your progress over time</li>
                                    <li><i class="fas fa-check text-success me-2"></i>Compare with previous results</li>
                                    <li><i class="fas fa-check text-success me-2"></i>Get personalized recommendations</li>
                                </ul>
                                <a href="index.php" class="btn btn-success">
                                    <i class="fas fa-user-plus me-2"></i>Back To Login?
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer class="text-center text-white mt-5 py-3">
        <div class="container">
            <p>&copy; 2025 EduTrack. Career Assessment - Guest Access</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Progress bar functionality
        window.addEventListener('scroll', function() {
            const winHeight = window.innerHeight;
            const docHeight = document.documentElement.scrollHeight;
            const scrollTop = window.pageYOffset;
            const scrollPercent = (scrollTop / (docHeight - winHeight)) * 100;
            document.getElementById('progressBar').style.width = scrollPercent + '%';
        });
    </script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>