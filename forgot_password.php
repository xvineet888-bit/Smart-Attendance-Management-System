<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
$msg='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 rate_limit('reset',5,600); $email=trim($_POST['email']??'');
 $q=$conn->prepare('SELECT id FROM users WHERE email=?');$q->bind_param('s',$email);$q->execute();$u=$q->get_result()->fetch_assoc();
 $base=getenv('APP_URL');$from=getenv('MAIL_FROM');
 if($u && $base && $from && filter_var($email,FILTER_VALIDATE_EMAIL)) {
  $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$id=$u['id'];
  $q=$conn->prepare('INSERT INTO password_resets VALUES (?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)');$q->bind_param('is',$id,$hash);$q->execute();
  mail($email,'Attendance password reset',rtrim($base,'/').'/reset_password.php?token='.$token,'From: '.$from);
 }
 $msg='If the account exists and email is configured, a reset link will be sent. Otherwise contact your administrator.';
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Forgot Password</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .card { background: white; padding: 30px; border-radius: 10px; width: 350px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; }
        input { width: 100%; padding: 10px; margin: 15px 0; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #3182ce; color: white; border: none; border-radius: 5px; cursor: pointer; }
        a { color: #3182ce; text-decoration: none; font-size: 14px; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="card">
        <h2>🔑 Forgot Password</h2>
        <p>Enter your email to receive a reset link.</p>
        <?php echo $msg; ?>
        <form method="POST"><?php echo csrf_field(); ?>
            <input type="email" name="email" placeholder="Enter your registered email" required>
            <button type="submit">Send Reset Link</button>
        </form>
        <br>
        <a href="login.php">Back to Login</a>
    </div>
</body>
</html>