<?php
// ===================== register.php =====================
// Halaman registrasi user

require_once 'config.php';

// If already logged in, redirect to home
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    
    // Validation
    if (empty($username) || empty($email) || empty($password)) {
        $error = 'Please fill in all required fields';
    } elseif (strlen($username) < 3) {
        $error = 'Username must be at least 3 characters';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } else {
        $result = registerUser($conn, $username, $email, $password, $full_name);
        if ($result['success']) {
            $success = 'Registration successful! Redirecting to home...';
            header("refresh:2;url=index.php");
        } else {
            $error = $result['error'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - MovieFlix</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Arial', sans-serif;
        }
        
        body {
            background: linear-gradient(rgba(0,0,0,0.8), rgba(0,0,0,0.8)), 
                        url('https://image.tmdb.org/t/p/original/wwemzKWzjKYJFfCeiB57q3r4Bcm.png');
            background-size: cover;
            background-position: center;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .register-container {
            background-color: rgba(0,0,0,0.85);
            padding: 40px;
            border-radius: 8px;
            width: 100%;
            max-width: 450px;
            box-shadow: 0 4px 30px rgba(0,0,0,0.5);
            border: 1px solid rgba(255,255,255,0.1);
        }
        
        .logo {
            text-align: center;
            font-size: 36px;
            font-weight: bold;
            color: #e50914;
            margin-bottom: 30px;
            letter-spacing: 2px;
        }
        
        h2 {
            color: white;
            margin-bottom: 25px;
            text-align: center;
            font-size: 28px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            color: #aaa;
            margin-bottom: 5px;
            font-size: 14px;
            font-weight: bold;
        }
        
        input[type="text"],
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 14px;
            background-color: #333;
            border: 1px solid #444;
            border-radius: 4px;
            color: white;
            font-size: 16px;
            transition: all 0.3s;
        }
        
        input[type="text"]:focus,
        input[type="email"]:focus,
        input[type="password"]:focus {
            outline: none;
            border-color: #e50914;
            background-color: #3a3a3a;
        }
        
        .btn-register {
            width: 100%;
            padding: 14px;
            background-color: #e50914;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }
        
        .btn-register:hover {
            background-color: #f40612;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(229, 9, 20, 0.4);
        }
        
        .btn-register:active {
            transform: translateY(0);
        }
        
        .error-message {
            background-color: rgba(229, 9, 20, 0.15);
            color: #e50914;
            padding: 14px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
            border: 1px solid #e50914;
            font-weight: bold;
        }
        
        .success-message {
            background-color: rgba(75, 181, 67, 0.15);
            color: #4BB543;
            padding: 14px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
            border: 1px solid #4BB543;
            font-weight: bold;
        }
        
        .login-link {
            text-align: center;
            margin-top: 25px;
            color: #aaa;
            font-size: 15px;
        }
        
        .login-link a {
            color: #e50914;
            text-decoration: none;
            font-weight: bold;
            margin-left: 5px;
            transition: color 0.3s;
        }
        
        .login-link a:hover {
            text-decoration: underline;
            color: #f40612;
        }
        
        .back-home {
            text-align: center;
            margin-top: 15px;
        }
        
        .back-home a {
            color: #aaa;
            text-decoration: none;
            font-size: 14px;
            transition: color 0.3s;
        }
        
        .back-home a:hover {
            color: #e50914;
        }
        
        .back-home i {
            margin-right: 5px;
        }
        
        .password-hint {
            font-size: 12px;
            color: #aaa;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .password-hint i {
            color: #e50914;
        }
        
        .footer-text {
            text-align: center;
            margin-top: 25px;
            color: #666;
            font-size: 12px;
        }
        
        .required-field::after {
            content: " *";
            color: #e50914;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="logo">MOVIEFLIX</div>
        <h2>Create Account</h2>
        
        <?php if ($error): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-circle"></i> 
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success-message">
                <i class="fas fa-check-circle"></i> 
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" onsubmit="return validateForm()">
            <div class="form-group">
                <label for="username" class="required-field">
                    <i class="fas fa-user"></i> Username
                </label>
                <input type="text" id="username" name="username" 
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" 
                       placeholder="Choose a username (min. 3 characters)"
                       required minlength="3">
            </div>
            
            <div class="form-group">
                <label for="email" class="required-field">
                    <i class="fas fa-envelope"></i> Email
                </label>
                <input type="email" id="email" name="email" 
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" 
                       placeholder="Enter your email address"
                       required>
            </div>
            
            <div class="form-group">
                <label for="full_name">
                    <i class="fas fa-user-circle"></i> Full Name (optional)
                </label>
                <input type="text" id="full_name" name="full_name" 
                       value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" 
                       placeholder="Enter your full name">
            </div>
            
            <div class="form-group">
                <label for="password" class="required-field">
                    <i class="fas fa-lock"></i> Password
                </label>
                <input type="password" id="password" name="password" 
                       placeholder="Create a password (min. 6 characters)"
                       required minlength="6">
                <div class="password-hint">
                    <i class="fas fa-info-circle"></i>
                    Minimum 6 characters
                </div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password" class="required-field">
                    <i class="fas fa-lock"></i> Confirm Password
                </label>
                <input type="password" id="confirm_password" name="confirm_password" 
                       placeholder="Re-enter your password"
                       required minlength="6">
            </div>
            
            <button type="submit" class="btn-register">
                <i class="fas fa-user-plus"></i> Create Account
            </button>
        </form>
        
        <div class="login-link">
            Already have an account? <a href="login.php">Sign in</a>
        </div>
        
        <div class="back-home">
            <a href="index.php"><i class="fas fa-arrow-left"></i> Back to Home</a>
        </div>
        
        <div class="footer-text">
            &copy; <?= date('Y') ?> MovieFlix. All rights reserved.
        </div>
    </div>

    <script>
        function validateForm() {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (password !== confirm) {
                alert('Passwords do not match!');
                return false;
            }
            
            // Additional client-side validation
            if (password.length < 6) {
                alert('Password must be at least 6 characters!');
                return false;
            }
            
            return true;
        }
        
        // Real-time password match validation
        document.getElementById('confirm_password').addEventListener('keyup', function() {
            const password = document.getElementById('password').value;
            const confirm = this.value;
            
            if (password !== confirm) {
                this.style.borderColor = '#e50914';
            } else {
                this.style.borderColor = '#4BB543';
            }
        });
        
        document.getElementById('password').addEventListener('keyup', function() {
            const confirm = document.getElementById('confirm_password').value;
            if (confirm !== '') {
                const password = this.value;
                if (password !== confirm) {
                    document.getElementById('confirm_password').style.borderColor = '#e50914';
                } else {
                    document.getElementById('confirm_password').style.borderColor = '#4BB543';
                }
            }
        });
    </script>
</body>
</html>