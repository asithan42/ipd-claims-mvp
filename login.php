<?php
// login.php - Login page

// Include configuration FIRST
require_once 'config.php';

// Include other files after config
require_once 'includes/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter username and password';
    } else {
        // Include auth functions
        require_once 'includes/auth.php';
        
        if (login($username, $password)) {
            $redirectUrl = isset($_SESSION['redirect_url']) ? $_SESSION['redirect_url'] : 'dashboard.php';
            unset($_SESSION['redirect_url']);
            header('Location: ' . $redirectUrl);
            exit();
        } else {
            $error = 'Invalid username or password';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - TPA Claims System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            line-height: 1.6;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
        }

        /* Form Group & Input Styles */
        .form-group {
            margin-bottom: 24px;
            position: relative;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            flex-direction: column;
        }

        .input-wrapper input {
            background: #ffffff;
            border: 1px solid #ced4da;
            border-radius: 8px;
            padding: 12px 16px;
            color: #333333;
            font-size: 16px;
            font-weight: 400;
            transition: all 0.3s ease;
            width: 100%;
            outline: none;
        }

        .input-wrapper input:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }

        .input-wrapper label {
            position: absolute;
            left: 16px;
            top: 12px;
            color: #6c757d;
            font-size: 16px;
            font-weight: 400;
            pointer-events: none;
            transition: all 0.2s ease;
        }

        .input-wrapper input:focus + label,
        .input-wrapper input:valid + label {
            top: -10px;
            left: 12px;
            font-size: 12px;
            background: #ffffff;
            padding: 0 5px;
            color: #0d6efd;
        }

        /* Error States */
        .form-group.error .input-wrapper input {
            border-color: #dc3545;
        }

        .error-container {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 16px;
            color: #721c24;
        }

        /* Button Styles */
        .btn {
            background: #0d6efd;
            border: none;
            border-radius: 8px;
            padding: 12px 24px;
            color: white;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn:hover {
            background: #0b5ed7;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(13, 110, 253, 0.2);
        }

        .btn:active {
            transform: translateY(0);
        }

        .login-card {
            background: #ffffff;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            padding: 40px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }

        .login-header {
            text-align: center;
            margin-bottom: 32px;
        }

        .login-header h2 {
            color: #333333;
            font-size: 1.75rem;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .login-header p {
            color: #6c757d;
            font-size: 1rem;
            font-weight: 400;
        }

        .logo-container {
            text-align: center;
            margin-bottom: 24px;
        }

        .logo-container img {
            width: 80px;
            height: 80px;
            object-fit: contain;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="logo-container">
                    <img src="<?php echo BASE_URL; ?>assets/system_img/bima-logo.png" alt="Company Logo">
                </div>
                <h2 style="margin-bottom: 5px;">Welcome</h2>
    <p style="margin: 0;">TPA Claims Management System</p>
    <p style="margin: 0;">Sign in to your account</p>
            </div>
            
            <?php if ($error): ?>
                <div class="error-container">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm">
                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="text" id="username" name="username" required autocomplete="username" autofocus>
                        <label for="username">Username</label>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <label for="password">Password</label>
                    </div>
                </div>

                <div class="d-grid mb-3">
                    <button type="submit" class="btn">
                        <span class="btn-text">Sign In</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add floating label functionality
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.input-wrapper input');
            
            inputs.forEach(input => {
                // Check if input has value on load
                if (input.value) {
                    input.classList.add('active');
                }
                
                // Add event listeners for focus and blur
                input.addEventListener('focus', function() {
                    this.parentElement.querySelector('label').style.opacity = 0.7;
                });
                
                input.addEventListener('blur', function() {
                    if (!this.value) {
                        this.parentElement.querySelector('label').style.opacity = 1;
                    }
                });
                
                // Add event listener for input to handle floating label
                input.addEventListener('input', function() {
                    if (this.value) {
                        this.classList.add('active');
                    } else {
                        this.classList.remove('active');
                    }
                });
            });
        });
    </script>
</body>
</html>