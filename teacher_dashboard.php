<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
confirm_mutation(['notify']);
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'teacher') { header("Location: login.php"); exit(); }

// --- 1. FETCH DATA ---
$notices = $conn->query("SELECT * FROM notices ORDER BY created_at DESC LIMIT 2"); // Fetch Notices
$subject_query = $conn->query("SELECT * FROM subjects ORDER BY name");
$branch_query = $conn->query("SELECT DISTINCT branch FROM users WHERE role='student' AND branch IS NOT NULL ORDER BY branch");

$pending_leaves_q = $conn->query("SELECT COUNT(*) as count FROM leave_requests WHERE status='Pending'");
$pending_leaves = $pending_leaves_q->fetch_assoc()['count'];

if (isset($_GET['notify'])) {
    echo "<script>alert('📧 Email delivery is not configured; no alert was sent.'); window.location.href='teacher_dashboard.php';</script>";
}

// --- 2. FILTER VARIABLES ---
$selected_branch = $_GET['branch'] ?? '';
$selected_date = $_GET['date'] ?? date('Y-m-d');
$selected_subject = $_GET['subject'] ?? '';

$students = null;
$attendance_map = []; 
$is_editing = false;

// --- 3. FETCH STUDENTS ---
if ($selected_branch && $selected_subject) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE role='student' AND branch=? ORDER BY roll_no ASC");
    $stmt->bind_param("s", $selected_branch);
    $stmt->execute();
    $students = $stmt->get_result();

    $stmt_att = $conn->prepare("SELECT student_id, status FROM attendance WHERE date=? AND subject=? AND student_id IN (SELECT id FROM users WHERE branch=?)");
    $stmt_att->bind_param("sss", $selected_date, $selected_subject, $selected_branch);
    $stmt_att->execute();
    $res_att = $stmt_att->get_result();
    
    while ($row = $res_att->fetch_assoc()) {
        $attendance_map[$row['student_id']] = $row['status'];
    }
    if (count($attendance_map) > 0) $is_editing = true;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Teacher Dashboard</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; padding: 40px; }
        .container { max-width: 1000px; margin: auto; padding-bottom: 80px; }
        
        .card { background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        h2 { color: #2d3748; margin: 0; }
        h3 { margin-top: 0; color: #4a5568; font-size: 16px; border-bottom: 1px solid #eee; padding-bottom: 10px; }

        /* Notice Board */
        .notice-board { background: #fffaf0; border: 1px solid #fbd38d; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .notice-item { margin-bottom: 10px; border-bottom: 1px dashed #fbd38d; padding-bottom: 10px; }
        .notice-item:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .notice-title { font-weight: bold; color: #c05621; font-size: 15px; }
        .notice-date { font-size: 11px; color: #718096; float: right; }
        .notice-msg { font-size: 13px; color: #2d3748; margin-top: 2px; }

        /* Form & Inputs */
        .filter-section { display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap; }
        .filter-group { flex: 1; min-width: 200px; }
        .filter-group label { display: block; font-weight: bold; margin-bottom: 5px; color: #2c5282; font-size: 13px; }
        select, input { width: 100%; padding: 10px; border: 1px solid #cbd5e0; border-radius: 6px; box-sizing: border-box; }
        
        /* Buttons */
        .btn-load { background: #3182ce; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: bold; height: 40px; }
        .btn-save { width: 100%; background: #48bb78; color: white; padding: 15px; border: none; border-radius: 8px; font-size: 16px; font-weight: bold; cursor: pointer; margin-top: 20px; }
        .btn-report { background: #4299e1; color: white; padding: 8px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; margin-right: 15px; }
        .btn-leave { background: #d69e2e; color: white; padding: 8px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; margin-right: 15px; display: inline-flex; align-items: center; }
        .btn-leave span { background: red; color: white; border-radius: 50%; padding: 2px 6px; font-size: 10px; margin-left: 5px; }
        .btn-notify { background: #e53e3e; color: white; padding: 5px 10px; border-radius: 5px; text-decoration: none; font-size: 12px; margin-left: 5px; }
        .logout { color: #e53e3e; text-decoration: none; font-weight: bold; }

        /* Badges */
        .badge-edit { background: #fff5f5; color: #c53030; border: 1px solid #feb2b2; padding: 5px 10px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .badge-new { background: #f0fff4; color: #2f855a; border: 1px solid #9ae6b4; padding: 5px 10px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .stat-badge { font-size: 12px; padding: 4px 8px; border-radius: 10px; font-weight: bold; margin-left: 10px; }
        .low-attendance { background: #fed7d7; color: #c53030; }
        .good-attendance { background: #c6f6d5; color: #2f855a; }

        /* Table */
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th { text-align: left; padding: 15px; color: #718096; border-bottom: 2px solid #edf2f7; background: #f7fafc; }
        td { padding: 15px; border-bottom: 1px solid #edf2f7; vertical-align: middle; }
        .student-avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; margin-right: 15px; vertical-align: middle; border: 2px solid #e2e8f0; }

        /* AI Widget */
        .ai-widget {
            position: fixed; bottom: 30px; right: 30px; 
            background: white; padding: 15px 25px; 
            border-radius: 50px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            display: flex; align-items: center; gap: 15px;
            border: 2px solid #4299e1;
            z-index: 1000;
            transition: all 0.3s;
        }
        .ai-btn {
            width: 50px; height: 50px; 
            border-radius: 50%; border: none; 
            background: #e53e3e; color: white; font-size: 24px; 
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 4px 10px rgba(229, 62, 62, 0.4);
            animation: pulse 2s infinite;
        }
        .ai-btn.listening { background: #38a169; animation: none; box-shadow: 0 0 15px #38a169; }
        .ai-status { font-weight: bold; color: #2d3748; font-size: 14px; min-width: 120px; }
        
        @keyframes pulse { 0% { transform: scale(1); } 50% { transform: scale(1.1); } 100% { transform: scale(1); } }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
<div class="container">
    <div class="header">
        <h2>👨‍🏫 Teacher Dashboard</h2>
        <div>
            <a href="teacher_otp.php" class="btn-report" style="background:#38a169;">🚀 Live OTP</a>
            <a href="teacher_view_register.php" class="btn-report">📊 Monthly Report</a>
            <a href="teacher_leave.php" class="btn-leave">🔔 Leave <?php if($pending_leaves > 0) echo "<span>$pending_leaves</span>"; ?></a>
            <a href="profile.php" style="text-decoration:none; background:#805ad5; color:white; padding:8px 15px; border-radius:5px; font-weight:bold; margin-right:15px;">👤 Profile</a>
            <a href="logout.php" class="logout">Logout</a>
        </div>
    </div>

    <!-- NOTICES SECTION -->
    <div class="notice-board">
        <h3 style="color:#c05621; border-color:#fbd38d;">📢 Latest Announcements</h3>
        <?php if($notices->num_rows > 0): ?>
            <?php while($n = $notices->fetch_assoc()) { ?>
                <div class="notice-item">
                    <span class="notice-date"><?php echo h($n['date']); ?></span>
                    <div class="notice-title"><?php echo h($n['title']); ?></div>
                    <div class="notice-msg"><?php echo h($n['message']); ?></div>
                </div>
            <?php } ?>
        <?php else: ?>
            <p style="color:#718096; font-size:13px;">No new notices.</p>
        <?php endif; ?>
    </div>

    <!-- 1. SELECT CLASS -->
    <div class="card">
        <form method="GET" class="filter-section">
            <div class="filter-group">
                <label>1. Class/Section:</label>
                <select name="branch" required>
                    <option value="">-- Select --</option>
                    <?php 
                    $branch_query->data_seek(0); 
                    while($b = $branch_query->fetch_assoc()) { ?>
                        <option value="<?php echo h($b['branch']); ?>" <?php if($selected_branch == $b['branch']) echo 'selected'; ?>>
                            <?php echo h($b['branch']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <div class="filter-group">
                <label>2. Date:</label>
                <input type="date" name="date" value="<?php echo h($selected_date); ?>" required>
            </div>
            <div class="filter-group">
                <label>3. Subject:</label>
                <select name="subject" required>
                    <option value="">-- Select --</option>
                    <?php 
                    $subject_query->data_seek(0);
                    while($sub = $subject_query->fetch_assoc()) {
                        $sel = ($selected_subject == $sub['name']) ? 'selected' : '';
                        echo "<option value='".h($sub['name'])."' $sel>".h($sub['name'])."</option>";
                    }
                    ?>
                </select>
            </div>
            <button type="submit" class="btn-load">Load</button>
        </form>
    </div>

    <!-- 2. ATTENDANCE TABLE -->
    <?php if ($selected_branch && $students && $students->num_rows > 0): ?>
        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <h3 style="margin:0; color:#2d3748;">
                    <?php echo h($selected_branch); ?> <span style="color:#718096; font-size:14px;">(<?php echo h($selected_subject); ?>)</span>
                </h3>
               
            </div>

            <form action="save_attendance.php" method="POST" id="attendanceForm"><?php echo csrf_field(); ?>
                <input type="hidden" name="attendance_date" value="<?php echo h($selected_date); ?>">
                <input type="hidden" name="subject" value="<?php echo h($selected_subject); ?>">

                <table>
                    <thead>
                        <tr>
                            <th width="15%">Roll No</th>
                            <th>Student Name</th>
                            <th>Avg %</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $students->fetch_assoc()) { 
                            $sid = $row['id'];
                            $roll = $row['roll_no'];
                            $roll_int = (int)substr($roll, -3); 
                            $name_lower = strtolower($row['name']);
                            $avatar_file = $row['avatar'] ? "avatar.php?file=".rawurlencode($row['avatar']) : "assets/default.svg";
                            
                            $total = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE student_id='$sid'")->fetch_assoc()['count'];
                            $present = $conn->query("SELECT COUNT(*) as count FROM attendance WHERE student_id='$sid' AND status='Present'")->fetch_assoc()['count'];
                            $percent = $total > 0 ? round(($present / $total) * 100) : 0;

                            $current_status = 'Present'; 
                            if ($is_editing && isset($attendance_map[$sid])) { $current_status = $attendance_map[$sid]; }
                        ?>
                        <tr class="student-row" data-name="<?php echo h($name_lower); ?>" data-roll="<?php echo h($roll_int); ?>">
                            <td style="font-weight:bold; color:#4a5568;"><?php echo h($roll); ?></td>
                            <td>
                                <img src="<?php echo h($avatar_file); ?>" class="student-avatar" onerror="this.src='assets/default.svg'">
                                <?php echo h($row['name']); ?>
                            </td>
                            <td>
                                <?php if ($total > 0 && $percent < 75): ?>
                                    <span class="stat-badge low-attendance">⚠️ <?php echo h($percent); ?>%</span>
                                    <a href="?notify=<?php echo h($row['email']); ?>" class="btn-notify">Alert</a>
                                <?php else: ?>
                                    <span class="stat-badge good-attendance">✅ <?php echo h($percent); ?>%</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <label style="margin-right:20px; color:green; font-weight:bold; cursor:pointer;">
                                    <input type="radio" class="radio-present" name="status[<?php echo h($sid); ?>]" value="Present" <?php if($current_status == 'Present') echo 'checked'; ?>> Present
                                </label>
                                <label style="color:red; font-weight:bold; cursor:pointer;">
                                    <input type="radio" class="radio-absent" name="status[<?php echo h($sid); ?>]" value="Absent" <?php if($current_status == 'Absent') echo 'checked'; ?>> Absent
                                </label>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
                <button type="submit" class="btn-save">Save Attendance</button>
            </form>
        </div>
    
        <div class="ai-widget">
            <button class="ai-btn" onclick="toggleVoice()"><span id="micIcon">🎙️</span></button>
            <div class="ai-status" id="aiStatus">Tap to Speak...</div>
        </div>

    <?php elseif ($selected_branch): ?>
        <p style="text-align:center; color:red; margin-top:20px;">No students found.</p>
    <?php endif; ?>
</div>

<script>
    let recognition;
    let isListening = false;

    if ('webkitSpeechRecognition' in window) {
        recognition = new webkitSpeechRecognition();
        recognition.continuous = true;
        recognition.interimResults = false;
        recognition.lang = 'en-US';

        recognition.onstart = function() {
            isListening = true;
            document.querySelector('.ai-btn').classList.add('listening');
            document.getElementById('aiStatus').innerText = "Listening...";
        };

        recognition.onend = function() {
            isListening = false;
            document.querySelector('.ai-btn').classList.remove('listening');
            document.getElementById('aiStatus').innerText = "Tap to Speak";
        };

        recognition.onresult = function(event) {
            const transcript = event.results[event.results.length - 1][0].transcript.toLowerCase().trim();
            document.getElementById('aiStatus').innerText = `"${transcript}"`;
            processCommand(transcript);
        };
    } else {
        document.querySelector('.ai-widget').style.display = 'none';
        alert("Voice features not supported in this browser. Use Chrome.");
    }

    function toggleVoice() {
        if (isListening) recognition.stop();
        else recognition.start();
    }

    function processCommand(cmd) {
        if (cmd.includes("save") || cmd.includes("submit")) {
            document.getElementById('attendanceForm').submit();
            return;
        }

        let status = null;
        if (cmd.includes("present")) status = 'Present';
        if (cmd.includes("absent")) status = 'Absent';
        
        if (!status) return;

        const matches = cmd.match(/(\d+)/);
        const cmdNumber = matches ? parseInt(matches[0], 10) : null;

        const rows = document.querySelectorAll('.student-row');
        let found = false;

        rows.forEach(row => {
            const fullName = row.getAttribute('data-name');
            const firstName = fullName.split(' ')[0];
            const rollInt = parseInt(row.getAttribute('data-roll'), 10);

            const nameMatch = cmd.includes(fullName) || cmd.includes(firstName);
            const rollMatch = (cmdNumber !== null && cmdNumber === rollInt);

            if (nameMatch || rollMatch) {
                row.querySelector(status === 'Present' ? '.radio-present' : '.radio-absent').checked = true;
                row.style.backgroundColor = status === 'Present' ? "#f0fff4" : "#fff5f5";
                
                const synth = window.speechSynthesis;
                const utterance = new SpeechSynthesisUtterance("Marked " + status);
                synth.speak(utterance);

                setTimeout(() => row.style.backgroundColor = "transparent", 2000);
                found = true;
            }
        });
        
        if(!found) console.log("No match for: " + cmd);
    }
</script>
</body>
</html>