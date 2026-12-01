<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
$msg='';$token=$_GET['token']??'';
if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)){http_response_code(400);exit('Invalid reset link');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 rate_limit('reset-submit',8,300);$pass=$_POST['new_password']??'';
 if(strlen($pass)<12){$msg='Use at least 12 characters.';}else{
 $hash=hash('sha256',$token);$conn->begin_transaction();
 $q=$conn->prepare('SELECT user_id FROM password_resets WHERE token_hash=? AND expires_at>NOW() FOR UPDATE');$q->bind_param('s',$hash);$q->execute();$u=$q->get_result()->fetch_assoc();
 if($u){$id=$u['user_id'];$pw=password_hash($pass,PASSWORD_DEFAULT);$q=$conn->prepare('UPDATE users SET password=? WHERE id=?');$q->bind_param('si',$pw,$id);$q->execute();$q=$conn->prepare('DELETE FROM password_resets WHERE user_id=?');$q->bind_param('i',$id);$q->execute();$msg='Password updated. You can now log in.';}else{$msg='Invalid or expired reset link.';}
 $conn->commit();}
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Reset Password</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .card { background: white; padding: 30px; border-radius: 10px; width: 350px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); text-align: center; }
        input { width: 100%; padding: 10px; margin: 15px 0; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #38a169; color: white; border: none; border-radius: 5px; cursor: pointer; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="card">
        <h2>🔄 Reset Password</h2>
        <p>Set a new password (at least 12 characters).</p>
        <?php echo $msg; ?>
        <form method="POST"><?php echo csrf_field(); ?>
            <input type="password" name="new_password" placeholder="New Password" required>
            <button type="submit">Update Password</button>
        </form>
    </div>
</body>
</html>
```

#### 3. Update `login.php` (Add Link)
Open your `login.php` and find the `<div class="hint">` section. Add this line just above it:

```html
<div style="margin-top: 10px; margin-bottom: 20px;">
    <a href="forgot_password.php" style="color: #667eea; text-decoration: none; font-size: 14px;">Forgot Password?</a>
</div>