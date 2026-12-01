<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$id = $_SESSION['user_id'];
$msg = "";
$success = false;

if (isset($_POST['upload'])) {
    try { $filename = store_upload($_FILES['file'], false); $stmt=$conn->prepare("UPDATE users SET avatar=? WHERE id=?"); $stmt->bind_param('si',$filename,$id); $stmt->execute(); $msg='Profile picture updated.'; $success=true; } catch (RuntimeException $e) { $msg='Invalid image or upload failed.'; }
}
// FETCH CURRENT USER INFO
$user = $conn->query("SELECT * FROM users WHERE id='$id'")->fetch_assoc();
$avatar = $user['avatar'] ? "avatar.php?file=".rawurlencode($user['avatar']) : "assets/default.svg";

// Determine Back Link
$back_link = "student_dashboard.php";
if ($user['role'] == 'teacher') $back_link = "teacher_dashboard.php";
if ($user['role'] == 'admin') $back_link = "admin_dashboard.php";
?>

<!DOCTYPE html>
<html>
<head>
    <title>My Profile</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; padding: 40px; display: flex; justify-content: center; }
        .card { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); width: 400px; text-align: center; }
        h2 { margin-top: 0; color: #2d3748; }
        
        .avatar-preview { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid #ebf8ff; margin-bottom: 20px; }
        
        input[type="file"] { margin: 20px 0; }
        button { background: #3182ce; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: bold; width: 100%; }
        button:hover { background: #2b6cb0; }
        
        .alert { padding: 10px; margin-bottom: 15px; border-radius: 5px; font-size: 14px; }
        .success { background: #c6f6d5; color: #276749; }
        .error { background: #fed7d7; color: #9b2c2c; }
        
        .back-link { display: block; margin-top: 20px; color: #718096; text-decoration: none; font-weight: bold; }
        .profile-card {display:block!important;text-align:center!important;}
        .profile-card .avatar-preview {display:block!important;float:none!important;margin: 20px auto!important;}
        .profile-card .alert {display:block!important;width:100%;text-align:center;}
        .profile-card form {display:block!important;}
        .profile-card input[type=file] {display:block;margin:20px auto;max-width:100%;}
        .profile-card p {color:var(--muted)!important;}
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="card profile-card">
        <h2>👤 My Profile</h2>
        <?php if ($msg !== ""): ?><div role="status" class="alert <?php echo $success ? 'success' : 'error'; ?>"><?php echo h($msg); ?></div><?php endif; ?>
        
        <img src="<?php echo h($avatar); ?>" class="avatar-preview" onerror="this.src='assets/default.svg'">
        
        <h3 style="margin:5px 0; color:#4a5568;"><?php echo h($user['name']); ?></h3>
        <p style="margin:0; color:#718096;"><?php echo h($user['email']); ?></p>
        
        <form method="POST" enctype="multipart/form-data" style="margin-top:20px; border-top:1px solid #eee; padding-top:20px;"><?php echo csrf_field(); ?>
            <p style="font-size:13px; color:#718096;">Upload a new photo (JPG/PNG)</p>
            <input type="file" name="file" required>
            <button type="submit" name="upload">Update Photo</button>
        </form>
        
        <a href="<?php echo h($back_link); ?>" class="back-link">← Back to Dashboard</a>
    </div>
</body>
</html>