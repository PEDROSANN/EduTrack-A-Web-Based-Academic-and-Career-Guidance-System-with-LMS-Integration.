<?php
session_start();
require 'db_connect.php';

// Enhanced cache prevention
header("Cache-Control: no-cache, no-store, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Redirect if coming from logout or session expired
if (isset($_GET['logout']) || isset($_GET['session_expired'])) {
    header("Location: index.php");
    exit();
}

$error = '';
if (isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("
        SELECT account_id, username, password, role, first_name, last_name 
        FROM tbl_accounts 
        WHERE username = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows === 1) {
        $row = $result->fetch_assoc();

        if (password_verify($password, $row['password'])) {
            $_SESSION['account_id'] = $row['account_id'];
            $_SESSION['role'] = $row['role'];
            $_SESSION['fullname'] = $row['first_name'] . " " . $row['last_name'];

            $redirect_pages = [
                'student' => 'student_dashboard.php',
                'parent' => 'parent_dashboard.php',
                'teacher' => 'teacher_dashboard.php',
                'admin' => 'admin_dashboard.php'
            ];
            
            $role = $row['role'];
            $redirect = isset($redirect_pages[$role]) ? $redirect_pages[$role] : 'student_dashboard.php';
            
            header("Location: $redirect");
            exit();
        } else {
            $error = "Invalid username or password!";
        }
    } else {
        $error = "Invalid username or password!";
    }
}

// Handle career test access
if (isset($_POST['take_career_test'])) {
    // Redirect to career test page (guests can access this)
    header("Location: careerpath_anonymous.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduTrack Portal - Login</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        :root {
            --primary: #4f46e5;
            --primary-light: #6366f1;
            --primary-dark: #4338ca;
            --secondary: #10b981;
            --secondary-light: #34d399;
            --secondary-dark: #059669;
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
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #ffffff;
            color: var(--text-primary);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            line-height: 1.6;
        }

        .login-container {
            background: var(--bg-primary);
            padding: 2.5rem;
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-xl);
            width: 100%;
            max-width: 420px;
            text-align: center;
            position: relative;
            overflow: hidden;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .login-container:hover {
            transform: translateY(-4px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
        }

        .login-header {
            margin-bottom: 2rem;
            position: relative;
        }

        .logo {
            font-size: 3rem;
            margin-bottom: 1rem;
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            display: inline-block;
            position: relative;
        }

        .logo::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--primary-light));
            border-radius: 2px;
        }

        h2 {
            margin-bottom: 0.5rem;
            color: var(--text-primary);
            font-weight: 700;
            font-size: 1.8rem;
        }

        .subtitle {
            color: var(--text-secondary);
            font-size: 0.95rem;
            margin-bottom: 2rem;
            line-height: 1.4;
        }

        .form-group {
            margin-bottom: 1.5rem;
            text-align: left;
            position: relative;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        input {
            width: 100%;
            padding: 1rem;
            border: 2px solid var(--border-color);
            border-radius: var(--radius-md);
            font-size: 1rem;
            box-sizing: border-box;
            transition: all 0.3s ease;
            background: var(--bg-primary);
            color: var(--text-primary);
        }

        input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.1);
        }

        .password-container {
            position: relative;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            padding: 0;
            width: auto;
            min-height: auto;
            color: var(--text-tertiary);
            box-shadow: none;
            margin: 0;
        }

        .toggle-password:hover {
            transform: translateY(-50%);
            box-shadow: none;
            background: none;
            color: var(--text-secondary);
        }

        .toggle-password i {
            font-size: 1rem;
            transition: opacity 0.2s ease;
        }

        button {
            width: 100%;
            padding: 1rem;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            border: none;
            color: white;
            font-size: 1rem;
            font-weight: 600;
            border-radius: var(--radius-md);
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 50px;
            box-shadow: 0 4px 14px 0 rgba(99, 102, 241, 0.4);
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px 0 rgba(99, 102, 241, 0.5);
            background: linear-gradient(135deg, var(--primary-dark), var(--primary));
        }

        button[type="submit"]:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px 0 rgba(99, 102, 241, 0.5);
            background: linear-gradient(135deg, var(--primary-dark), var(--primary));
        }

        .career-test-btn {
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            box-shadow: 0 4px 14px 0 rgba(34, 197, 94, 0.4);
        }

        .career-test-btn:hover {
            background: linear-gradient(135deg, var(--secondary-dark), var(--secondary));
            box-shadow: 0 6px 20px 0 rgba(34, 197, 94, 0.5);
        }

        .divider {
            display: flex;
            align-items: center;
            margin: 1.5rem 0;
            color: var(--text-tertiary);
            font-size: 0.9rem;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid var(--border-color);
        }

        .divider::before {
            margin-right: 10px;
        }

        .divider::after {
            margin-left: 10px;
        }

        .note {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-top: 1.5rem;
            line-height: 1.5;
            padding: 1rem;
            background: var(--bg-secondary);
            border-radius: var(--radius-md);
            border-left: 4px solid var(--secondary);
        }

        .error-message {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            padding: 1rem;
            border-radius: var(--radius-lg);
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--danger);
            text-align: left;
            font-weight: 500;
            box-shadow: var(--shadow-sm);
        }

        .success-message {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            padding: 1rem;
            border-radius: var(--radius-lg);
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--success);
            text-align: left;
            font-weight: 500;
            box-shadow: var(--shadow-sm);
        }

        /* Mobile-specific styles */
        @media (max-width: 480px) {
            body {
                padding: 15px;
                align-items: flex-start;
                min-height: 100vh;
                height: auto;
            }

            .login-container {
                padding: 2rem 1.5rem;
                margin-top: 20px;
                margin-bottom: 20px;
            }

            .logo {
                font-size: 2.5rem;
            }

            h2 {
                font-size: 1.5rem;
            }

            .subtitle {
                font-size: 0.9rem;
                margin-bottom: 1.5rem;
            }

            input {
                padding: 0.875rem;
                font-size: 16px;
            }

            button {
                padding: 0.875rem;
                font-size: 1rem;
            }

            .note {
                font-size: 0.8rem;
            }
        }

        /* Animation keyframes */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .login-container {
            animation: fadeInUp 0.6s ease-out;
        }

        .error-message {
            animation: shake 0.5s ease-in-out;
        }

        .success-message {
            animation: slideIn 0.5s ease-out;
        }
    </style>
</head>
<body>

    <div class="login-container">
        <div class="login-header">
            <div class="logo">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <h2>Welcome to EduTrack</h2>
            <p class="subtitle">Your comprehensive academic progress tracking platform</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="error-message">
                <strong>Login Failed:</strong> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['logout']) && $_GET['logout'] == 1): ?>
            <div class="success-message">
                <strong>Success:</strong> You have been successfully logged out.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['registered']) && $_GET['registered'] == 1): ?>
            <div class="success-message">
                <strong>Welcome!</strong> Your account has been created successfully. Please log in.
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="form-group">
                <label class="form-label" for="username">Username</label>
                <input type="text" id="username" name="username" placeholder="Enter your username" required autofocus>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <div class="password-container">
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                    <button type="button" class="toggle-password" id="togglePassword">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" name="login">
                <i class="fas fa-sign-in-alt"></i> Login to Portal
            </button>
        </form>

        <div class="divider">OR</div>

        <form method="post">
            <button type="submit" name="take_career_test" class="career-test-btn">
                <i class="fas fa-clipboard-check"></i> Take Career Test
            </button>
        </form>

        <p class="note">
            <strong>New to Career Test?</strong> Take our assessment to discover your ideal career path based on your skills and interests. No login required!
        </p>
    </div>

    <script>
    // Password toggle functionality
    document.addEventListener('DOMContentLoaded', function() {
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        if (togglePassword && passwordInput) {
            // Show eye-slash when user starts typing
            passwordInput.addEventListener('input', function() {
                const icon = togglePassword.querySelector('i');
                if (this.value.length > 0) {
                    // Show eye-slash when there's text
                    icon.className = 'fas fa-eye-slash';
                } else {
                    // Show regular eye when empty
                    icon.className = 'fas fa-eye';
                }
            });

            // Toggle password visibility on click
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                const icon = this.querySelector('i');
                // Toggle between eye and eye-slash
                if (type === 'text') {
                    icon.className = 'fas fa-eye';
                } else {
                    icon.className = 'fas fa-eye-slash';
                }
            });
        }

        // Enhanced input animations
        const inputs = document.querySelectorAll('input');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.style.transform = 'scale(1.02)';
            });
            input.addEventListener('blur', function() {
                this.style.transform = 'scale(1)';
            });
        });

        // Enhanced back button prevention
        if (window.history && window.history.pushState) {
            window.history.pushState(null, null, window.location.href);
            window.onpopstate = function() {
                window.history.pushState(null, null, window.location.href);
            };
        }
        
        if (performance.navigation.type === 2) {
            window.location.reload(true);
        }

        // Add some interactive effects
        const buttons = document.querySelectorAll('button[type="submit"]');
        buttons.forEach(button => {
            button.addEventListener('mousedown', function() {
                this.style.transform = 'translateY(0)';
            });
            button.addEventListener('mouseup', function() {
                this.style.transform = 'translateY(-2px)';
            });
            button.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
            });
        });

        // Auto-focus username field on load
        const usernameInput = document.querySelector('input[name="username"]');
        if (usernameInput) {
            setTimeout(() => {
                usernameInput.focus();
            }, 100);
        }
    });

    // Add floating animation to career test button
    document.addEventListener('DOMContentLoaded', function() {
        const careerBtn = document.querySelector('.career-test-btn');
        if (careerBtn) {
            setInterval(() => {
                careerBtn.style.transform = 'translateY(-3px)';
                setTimeout(() => {
                    careerBtn.style.transform = 'translateY(-2px)';
                }, 500);
            }, 2000);
        }
    });

    // Handle mobile keyboard appearance
    window.addEventListener('resize', function() {
        if (window.innerHeight < 500) {
            document.body.style.alignItems = 'flex-start';
        } else {
            document.body.style.alignItems = 'center';
        }
    });

    // Prevent zoom on iOS for inputs
    document.addEventListener('touchstart', function() {}, {passive: true});
    </script>
</body>
</html>
<?php $conn->close(); ?>