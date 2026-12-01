<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'teacher') { header("Location: login.php"); exit(); }

$generated_otp = "";
$msg = "";

// FETCH DROPDOWNS
$subject_query = $conn->query("SELECT * FROM subjects ORDER BY name");
$branch_query = $conn->query("SELECT DISTINCT branch FROM users WHERE role='student' AND branch IS NOT NULL ORDER BY branch");

// HANDLE GENERATION
if (isset($_POST['generate'])) {
    $branch = $_POST['branch'];
    $subject = $_POST['subject'];
    
    // Generate Random 4-Digit Code
    $generated_otp = random_int(100000, 999999);
    
    // Delete old sessions for this class
    $del = $conn->prepare("DELETE FROM active_sessions WHERE branch=? AND subject=?"); $del->bind_param("ss", $branch, $subject); $del->execute();
    
    // Insert New Session using MySQL time (DATE_ADD) to prevent Timezone issues
    // Increased to 10 MINUTES for testing
    $stmt = $conn->prepare("INSERT INTO active_sessions (otp_code, branch, subject, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))");
    $stmt->bind_param("sss", $generated_otp, $branch, $subject);
    $stmt->execute();
    
    $msg = "Code Generated! Valid for 10 Minutes.";
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Live Attendance Mode</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #2d3748; color: white; display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100vh; margin: 0; }
        .container { text-align: center; background: white; color: #2d3748; padding: 40px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); width: 500px; }
        h1 { margin: 0 0 20px 0; }
        select, button { padding: 15px; font-size: 18px; margin: 10px 0; width: 100%; border-radius: 10px; border: 2px solid #cbd5e0; }
        button { background: #48bb78; color: white; border: none; font-weight: bold; cursor: pointer; }
        button:hover { background: #38a169; }
        
        .otp-display { font-size: 80px; font-weight: bold; letter-spacing: 10px; color: #2d3748; margin: 20px 0; background: #f7fafc; border: 4px dashed #4299e1; padding: 20px; border-radius: 15px; }
        .timer { font-size: 20px; color: #e53e3e; font-weight: bold; margin-top: 10px; }
        .back-link { margin-top: 20px; display: block; color: #718096; text-decoration: none; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<div class="container">
    <?php if ($generated_otp): ?>
        <h2>🚀 Live Attendance Session</h2>
        <p>Tell students to enter this code:</p>
        
        <div class="otp-display"><?php echo h($generated_otp); ?></div>
        
        <!-- Timer Display (10 Minutes) -->
        <div class="timer" id="countdown">Time Left: 5:00</div>
        
        <p>Class: <b><?php echo h($_POST['branch']); ?></b> | Subject: <b><?php echo h($_POST['subject']); ?></b></p>
        
        <a href="teacher_otp.php" style="background:#e53e3e; color:white; padding:10px 20px; text-decoration:none; border-radius:5px; display:inline-block; margin-top:20px;">Stop Session</a>

        <script>
            let timeLeft = 300; // 10 minutes in seconds
            const timerElement = document.getElementById('countdown');
            
            const countdown = setInterval(() => {
                if (timeLeft <= 0) {
                    clearInterval(countdown);
                    timerElement.innerText = "EXPIRED";
                    timerElement.style.color = "grey";
                } else {
                    let minutes = Math.floor(timeLeft / 60);
                    let seconds = timeLeft % 60;
                    timerElement.innerText = `Time Left: ${minutes}:${seconds < 10 ? '0' : ''}${seconds}`;
                    timeLeft--;
                }
            }, 1000);
        </script>

    <?php else: ?>
        <h1>🎙️ Start Live Session</h1>
        <p>Project this on the screen for students.</p>
        
        <form method="POST"><?php echo csrf_field(); ?>
            <label style="display:block; text-align:left; font-weight:bold;">Select Class:</label>
            <select name="branch" required>
                <option value="">-- Choose Class --</option>
                <?php while($b = $branch_query->fetch_assoc()) { echo "<option value='".$b['branch']."'>".$b['branch']."</option>"; } ?>
            </select>
            
            <label style="display:block; text-align:left; font-weight:bold;">Select Subject:</label>
            <select name="subject" required>
                <option value="">-- Choose Subject --</option>
                <?php while($s = $subject_query->fetch_assoc()) { echo "<option value='".$s['name']."'>".$s['name']."</option>"; } ?>
            </select>
            
            <button type="submit" name="generate">Generate Code</button>
        </form>
        
        <a href="teacher_dashboard.php" class="back-link">Back to Dashboard</a>
    <?php endif; ?>
</div>

</body>
</html>