<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';

// Check if logged in
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$msg = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];
    $uid = $_SESSION['user_id'];

    // 1. Fetch current password hash from DB
    $stmt = $conn->prepare("SELECT password, role FROM users WHERE id=?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    // 2. Verify Current Password
    if (password_verify($current_pass, $row['password'])) {
        
        // 3. Check if New Passwords match
        if ($new_pass === $confirm_pass && strlen($new_pass)>=12) {
            
            // 4. Update Password
            $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $update_stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $update_stmt->bind_param("si", $new_hash, $uid);
            
            if ($update_stmt->execute()) {
                $msg = "<div class='alert success'>✅ Password Changed Successfully!</div>";
            } else {
                $msg = "<div class='alert error'>❌ Database Error.</div>";
            }
            
        } else {
            $msg = "<div class='alert error'>❌ New passwords do not match.</div>";
        }
    } else {
        $msg = "<div class='alert error'>❌ Current password is incorrect.</div>";
    }
}

// Determine where the "Back" button goes based on role
$back_link = "student_dashboard.php";
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] == 'teacher') $back_link = "teacher_dashboard.php";
    if ($_SESSION['role'] == 'admin') $back_link = "admin_dashboard.php";
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Change Password</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .card { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); width: 400px; }
        h2 { margin-top: 0; color: #2d3748; text-align: center; }
        
        label { display: block; margin-top: 15px; font-weight: bold; color: #4a5568; font-size: 14px; }
        input { width: 100%; padding: 12px; margin-top: 5px; border: 1px solid #cbd5e0; border-radius: 6px; box-sizing: border-box; }
        
        button { width: 100%; margin-top: 25px; padding: 12px; background: #3182ce; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; transition: 0.2s; }
        button:hover { background: #2b6cb0; }
        
        .alert { padding: 12px; margin-bottom: 20px; border-radius: 6px; font-size: 14px; text-align: center; }
        .success { background: #c6f6d5; color: #276749; border: 1px solid #9ae6b4; }
        .error { background: #fed7d7; color: #9b2c2c; border: 1px solid #feb2b2; }
        
        .back-link { display: block; text-align: center; margin-top: 20px; color: #718096; text-decoration: none; font-size: 14px; }
        .back-link:hover { color: #2d3748; text-decoration: underline; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="card">
        <h2>🔐 Change Password</h2>
        <?php echo $msg; ?>
        
        <form method="POST"><?php echo csrf_field(); ?>
            <label>Current Password</label>
            <input type="password" name="current_password" required placeholder="Enter current password">
            
            <label>New Password</label>
            <input type="password" name="new_password" required placeholder="Enter new password">
            
            <label>Confirm New Password</label>
            <input type="password" name="confirm_password" required placeholder="Type new password again">
            
            <button type="submit">Update Password</button>
        </form>
        
        <a href="<?php echo h($back_link); ?>" class="back-link">← Back to Dashboard</a>
    </div>
</body>
</html>