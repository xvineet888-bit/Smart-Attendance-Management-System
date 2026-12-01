<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $scope = 'login-account-v2:' . hash('sha256', strtolower($email));
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $bucket = hash('sha256', $scope . '|' . $ip . '|');
    $globalBucket = hash('sha256', 'login-ip-v2|' . $ip . '|');
    $check = $conn->prepare('SELECT bucket, hits FROM rate_limits WHERE bucket IN (?, ?) AND expires_at > NOW()');
    $check->bind_param('ss', $bucket, $globalBucket);
    $check->execute();
    $limits = $check->get_result();
    while ($limit = $limits->fetch_assoc()) {
        if ($limit['hits'] >= ($limit['bucket'] === $bucket ? 8 : 40)) {
            http_response_code(429);
            exit('Too many failed attempts. Try again later.');
        }
    }

    // 1. Get user by Email
    $stmt = $conn->prepare("SELECT * FROM users WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        
        // 2. Verify Encrypted Password
        if (password_verify($password, $row['password'])) {
            $clear = $conn->prepare('DELETE FROM rate_limits WHERE bucket = ?');
            $clear->bind_param('s', $bucket);
            $clear->execute();
            session_regenerate_id(true);
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['name'] = $row['name'];
            $_SESSION['role'] = $row['role'];
            
            // Redirect based on role
            if ($row['role'] == 'admin') header("Location: admin_dashboard.php");
            elseif ($row['role'] == 'teacher') header("Location: teacher_dashboard.php");
            else header("Location: student_dashboard.php");
            exit();
        } else {
            $error = "Invalid email or password";
        }
    } else {
        $error = "Invalid email or password";
    }
    rate_limit($scope, 8, 300);
    rate_limit('login-ip-v2', 40, 300);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | College ERP</title>
    
    <!-- PWA MANIFEST LINK (CRITICAL FOR INSTALL BUTTON) -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#2563eb">
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .login-container { background-color: #ffffff; width: 100%; max-width: 400px; padding: 40px; border-radius: 8px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); border: 1px solid #e5e7eb; }
        .logo-section { text-align: center; margin-bottom: 30px; }
        .logo-icon { font-size: 40px; margin-bottom: 10px; }
        h2 { color: #111827; font-weight: 600; font-size: 24px; margin: 0; }
        p.subtitle { color: #6b7280; font-size: 14px; margin-top: 8px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; font-size: 14px; font-weight: 500; color: #374151; margin-bottom: 8px; }
        input { width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; box-sizing: border-box; }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); }
        button { width: 100%; padding: 12px; background-color: #2563eb; color: white; border: none; border-radius: 6px; font-size: 14px; font-weight: 500; cursor: pointer; transition: background-color 0.2s; }
        button:hover { background-color: #1d4ed8; }
        .error-message { background-color: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px; border-radius: 6px; font-size: 13px; margin-bottom: 20px; text-align: center; }
        .footer-link { text-align: center; margin-top: 20px; }
        .footer-link a { color: #2563eb; text-decoration: none; font-size: 14px; font-weight: 500; }
        .footer-text { text-align: center; margin-top: 30px; font-size: 12px; color: #9ca3af; }
    </style>

<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

    <div class="login-container">
        <div class="logo-section">
            <div class="logo-icon">🏛️</div>
            <h2>Attendance Portal</h2>
            <p class="subtitle">Sign in to your account</p>
        </div>

        <?php if($error): ?>
            <div class="error-message"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="on"><?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required placeholder="name@college.edu" autocomplete="username">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="••••••••" autocomplete="current-password">
            </div>

            <button type="submit">Sign In</button>
        </form>

        <div class="footer-link">
            <a href="forgot_password.php">Forgot your password?</a>
        </div>
        
        <div class="footer-text">
            &copy; <?php echo date("Y"); ?> College ERP System. All rights reserved.
        </div>
    </div>

    <!-- PWA SERVICE WORKER REGISTRATION (REQUIRED FOR INSTALL BUTTON) -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('service-worker.js')
                    .then(registration => {
                        console.log('ServiceWorker registered with scope:', registration.scope);
                    })
                    .catch(err => {
                        console.log('ServiceWorker registration failed:', err);
                    });
            });
        }
    </script>

</body>
</html>