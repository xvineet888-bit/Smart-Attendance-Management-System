<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';

// --- TIMEZONE FIX ---
date_default_timezone_set('Asia/Kolkata');

// Auth Check
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'student') { 
    header("Location: login.php"); 
    exit(); 
}

$id = $_SESSION['user_id'];
$name = $_SESSION['name'];

// --- FETCH ATTENDANCE CRITERIA (DYNAMIC) ---
$criteria = 75; // Default fallback
$check_table = $conn->query("SHOW TABLES LIKE 'settings'");
if ($check_table && $check_table->num_rows > 0) {
    $criteria_q = $conn->query("SELECT setting_value FROM settings WHERE setting_key='attendance_target'");
    if ($criteria_q && $criteria_q->num_rows > 0) {
        $criteria = intval($criteria_q->fetch_assoc()['setting_value']);
    }
}

// --- 1. HANDLE LIVE ATTENDANCE (OTP) ---
$otp_msg = "";
if (isset($_POST['submit_otp'])) {
    rate_limit('otp', 5, 300);
    $entered_otp = trim($_POST['otp_code']);
    $stmt = $conn->prepare("SELECT * FROM active_sessions WHERE otp_code=? AND expires_at > NOW() AND branch=(SELECT branch FROM users WHERE id=".(int)$id.")");
    $stmt->bind_param("s", $entered_otp);
    $stmt->execute();
    $session_result = $stmt->get_result();
    
    if ($session_result->num_rows > 0) {
        $session = $session_result->fetch_assoc();
        $user_q = $conn->query("SELECT branch FROM users WHERE id='$id'");
        $student_branch = $user_q->fetch_assoc()['branch'];
        
        if ($student_branch == $session['branch']) {
            $date = date('Y-m-d');
            $subject = $session['subject'];
            $mark_stmt = $conn->prepare("INSERT INTO attendance (student_id, date, subject, status) VALUES (?, ?, ?, 'Present') ON DUPLICATE KEY UPDATE status='Present'");
            $mark_stmt->bind_param("iss", $id, $date, $subject);
            
            if ($mark_stmt->execute()) {
                $otp_msg = "<div class='alert-success'>✅ Success! You are marked Present for <b>".h($subject)."</b>.</div>";
            } else {
                $otp_msg = "<div class='alert-error'>❌ Database Error.</div>";
            }
        } else {
            $otp_msg = "<div class='alert-error'>❌ Wrong Class! This code is for " . h($session['branch']) . " only.</div>";
        }
    } else {
        $otp_msg = "<div class='alert-error'>❌ Invalid or Expired Code.</div>";
    }
}

// --- 2. OVERALL STATS ---
$stats_query = $conn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
        SUM(CASE WHEN status = 'Leave' THEN 1 ELSE 0 END) as leaves
    FROM attendance 
    WHERE student_id='$id'
");

$stats = $stats_query->fetch_assoc();
$total_classes = $stats['total'] ?? 0;
$days_present = $stats['present'] ?? 0;
$days_absent = $stats['absent'] ?? 0;
$days_leave = $stats['leaves'] ?? 0;

$effective_total = $days_present + $days_absent; 
$overall_percent = $effective_total > 0 ? round(($days_present / $effective_total) * 100) : 0;

// --- 3. NOTICES ---
$notices = $conn->query("SELECT * FROM notices ORDER BY created_at DESC LIMIT 2");

// --- 4. SUBJECT-WISE STATS ---
$subject_stats = [];
$sub_query = $conn->query("SELECT subject, COUNT(*) as total, SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present FROM attendance WHERE student_id='$id' GROUP BY subject");
while ($row = $sub_query->fetch_assoc()) {
    $sub_percent = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100) : 0;
    $subject_stats[] = ['name' => $row['subject'], 'total' => $row['total'], 'present' => $row['present'], 'percent' => $sub_percent];
}

// --- 5. DAILY VIEW LOGIC (Calendar) ---
$view_date = (isset($_GET['view_date']) && !empty($_GET['view_date'])) ? $_GET['view_date'] : date('Y-m-d');
$prev_date = date('Y-m-d', strtotime($view_date . ' -1 day'));
$next_date = date('Y-m-d', strtotime($view_date . ' +1 day'));

$daily_stmt = $conn->prepare("SELECT * FROM attendance WHERE student_id=? AND date=? ORDER BY subject ASC");
$daily_stmt->bind_param("is", $id, $view_date);
$daily_stmt->execute();
$daily_result = $daily_stmt->get_result();

// --- 6. HISTORY MATRIX ---
$matrix_subjects = [];
$sub_header_q = $conn->query("SELECT DISTINCT subject FROM attendance WHERE student_id='$id' ORDER BY subject");
while($s = $sub_header_q->fetch_assoc()) { $matrix_subjects[] = $s['subject']; }

$matrix_data = [];
$history_q = $conn->query("SELECT * FROM attendance WHERE student_id='$id' ORDER BY date DESC");
while($row = $history_q->fetch_assoc()) {
    $d = $row['date'];
    $sub = $row['subject'];
    $st = $row['status'];
    $matrix_data[$d][$sub] = $st;
}

// --- BUNK PREDICTOR ---
$bunk_text = "";
$bunk_class = "";
if ($effective_total > 0) {
    if ($overall_percent < $criteria && $criteria < 100) {
        $needed = ceil(($criteria * $effective_total - 100 * $days_present) / (100 - $criteria));
        if ($needed <= 0) $needed = 1;
    } else {
        $bunkable = floor((100 * $days_present - $criteria * $effective_total) / $criteria);
        if ($bunkable < 0) $bunkable = 0;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>My Attendance</title>
    <!-- Libraries -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; padding: 40px; margin: 0; }
        .container { max-width: 1100px; margin: auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        
        /* HEADER with Dropdown */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 2px solid #edf2f7; }
        .header h2 { margin: 0; color: #2d3748; }
        .header p { margin: 5px 0 0; color: #718096; font-size: 14px; }
        
        .nav-group { display: flex; align-items: center; gap: 10px; }
        
        /* Buttons */
        .btn-action { text-decoration: none; padding: 10px 15px; border-radius: 6px; color: white; font-weight: bold; font-size: 13px; border: none; cursor: pointer; display: inline-block; }
        .bg-indigo { background: #5a67d8; }
        .bg-indigo:hover { background: #4c51bf; }
        .bg-gray { background: #4a5568; }
        .bg-red { background: #e53e3e; }
        
        /* DROPDOWN STYLES */
        .dropdown { position: relative; display: inline-block; }
        .dropbtn { background-color: #2d3748; color: white; padding: 10px 15px; font-size: 13px; font-weight: bold; border: none; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 5px; }
        .dropdown-content { display: none; position: absolute; right: 0; background-color: #ffffff; min-width: 180px; box-shadow: 0 8px 16px rgba(0,0,0,0.15); z-index: 100; border-radius: 8px; border: 1px solid #e2e8f0; overflow: hidden; margin-top: 5px; }
        .dropdown-content a, .dropdown-content button { color: #2d3748; padding: 12px 16px; text-decoration: none; display: block; font-size: 13px; text-align: left; width: 100%; background: none; border: none; cursor: pointer; transition: background 0.2s; font-weight: 500; font-family: inherit; }
        .dropdown-content a:hover, .dropdown-content button:hover { background-color: #f7fafc; color: #3182ce; }
        .dropdown:hover .dropdown-content { display: block; }

        /* Other Styles (Same as before) */
        h3 { color: #4a5568; font-size: 18px; margin-bottom: 15px; border-bottom: 2px solid #edf2f7; padding-bottom: 10px; margin-top: 30px; }
        
        .otp-section { background: #2d3748; color: white; padding: 20px; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; box-shadow: 0 4px 10px rgba(45, 55, 72, 0.3); }
        .otp-input { padding: 10px; font-size: 20px; letter-spacing: 5px; text-align: center; width: 120px; border-radius: 5px; border: none; font-weight: bold; }
        .btn-otp { background: #48bb78; color: white; border: none; padding: 10px 20px; border-radius: 5px; font-weight: bold; cursor: pointer; margin-left: 10px; font-size: 16px; }
        .alert-success { background: #c6f6d5; color: #276749; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #9ae6b4; }
        .alert-error { background: #fed7d7; color: #9b2c2c; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #feb2b2; }

        .top-section { display: grid; grid-template-columns: 2fr 1fr; gap: 30px; margin-bottom: 30px; }
        .stats-container { display: flex; gap: 15px; margin-bottom: 20px; }
        .stat-card { flex: 1; padding: 20px; border-radius: 10px; color: white; text-align: center; }
        .stat-good { background: linear-gradient(135deg, #48bb78 0%, #38a169 100%); }
        .stat-bad { background: linear-gradient(135deg, #f56565 0%, #c53030 100%); }
        .stat-number { font-size: 32px; font-weight: bold; }
        .stat-label { font-size: 12px; opacity: 0.9; }
        
        .chart-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 15px; display: flex; justify-content: center; align-items: center; height: 300px; }
        
        .notice-board { background: #fffaf0; border: 1px solid #fbd38d; padding: 15px; border-radius: 8px; margin-bottom: 30px; }
        .notice-item { margin-bottom: 10px; border-bottom: 1px dashed #fbd38d; padding-bottom: 10px; }
        .notice-item:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .notice-title { font-weight: bold; color: #c05621; }
        .notice-date { float: right; font-size: 11px; color: #718096; }
        .notice-msg { font-size: 13px; color: #2d3748; }

        .predictor-box { background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%); color: white; padding: 30px; border-radius: 20px; margin-bottom: 40px; display: flex; align-items: center; justify-content: space-between; gap: 30px; box-shadow: 0 15px 30px rgba(37, 117, 252, 0.3); border: 1px solid rgba(255,255,255,0.2); position: relative; overflow: hidden; }
        .predictor-box::before { content: ''; position: absolute; top: -50px; right: -50px; width: 150px; height: 150px; background: rgba(255,255,255,0.1); border-radius: 50%; }
        .predictor-info { flex: 1; z-index: 1; }
        .predictor-info h4 { margin: 0 0 10px 0; font-size: 22px; font-weight: 800; }
        .predictor-info p { margin: 0; font-size: 15px; opacity: 0.9; }
        .predictor-controls { flex: 1; background: rgba(255,255,255,0.15); padding: 20px; border-radius: 15px; display: flex; flex-direction: column; gap: 10px; backdrop-filter: blur(5px); z-index: 1; }
        .range-label { font-size: 14px; font-weight: bold; display: flex; justify-content: space-between; }
        input[type=range] { -webkit-appearance: none; width: 100%; height: 8px; background: rgba(255,255,255,0.3); border-radius: 5px; outline: none; cursor: pointer; }
        input[type=range]::-webkit-slider-thumb { -webkit-appearance: none; width: 22px; height: 22px; background: #fff; border-radius: 50%; box-shadow: 0 0 10px rgba(0,0,0,0.2); }
        .result-box { text-align: center; min-width: 120px; z-index: 1; }
        .result-label { font-size: 12px; text-transform: uppercase; letter-spacing: 1px; opacity: 0.8; }
        .predictor-result { font-size: 48px; font-weight: 900; line-height: 1; text-shadow: 0 4px 10px rgba(0,0,0,0.2); }

        .subject-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; margin-bottom: 30px; }
        .sub-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; text-align: center; }
        .sub-name { font-weight: bold; color: #2d3748; margin-bottom: 5px; }
        .sub-percent { font-size: 24px; font-weight: bold; }
        .text-green { color: #38a169; } .text-red { color: #e53e3e; }

        .daily-view-container { background: white; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; margin-top: 20px; }
        .daily-nav { background: #2d3748; padding: 15px; display: flex; justify-content: space-between; align-items: center; color: white; }
        .nav-btn { background: rgba(255,255,255,0.2); color: white; padding: 5px 15px; border-radius: 20px; text-decoration: none; font-size: 14px; transition: background 0.2s; }
        .nav-btn:hover { background: rgba(255,255,255,0.3); }
        .date-picker-input { background: white; border: none; padding: 5px 10px; border-radius: 4px; font-weight: bold; color: #2d3748; }

        table { width: 100%; border-collapse: collapse; }
        th { background: #f7fafc; color: #4a5568; padding: 15px; text-align: left; border-bottom: 2px solid #edf2f7; }
        td { padding: 15px; border-bottom: 1px solid #edf2f7; font-weight: 500; }
        .status-badge { padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .st-Present { background: #c6f6d5; color: #22543d; }
        .st-Absent { background: #fed7d7; color: #742a2a; }
        .st-Leave { background: #feebc8; color: #744210; }
        
        .matrix-container { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
        .matrix-table th { background: #4299e1; color: white; border: 1px solid #3182ce; text-align: center; white-space: nowrap; }
        .matrix-table td { border: 1px solid #edf2f7; text-align: center; }
        .cell-P { color: #38a169; font-weight: bold; background: #f0fff4; }
        .cell-A { color: #e53e3e; font-weight: bold; background: #fff5f5; }
        .cell-L { color: #d69e2e; font-weight: bold; background: #fffaf0; }
        .cell-dash { color: #cbd5e0; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
<div class="container">
    <div class="header">
        <div>
            <h2>Welcome, <?php echo h($name); ?></h2>
            <p>Student Portal (Target: <?php echo h($criteria); ?>%)</p>
        </div>
        
        <!-- NAV BUTTONS -->
        <div class="nav-group">
            
            <!-- Quick Actions Dropdown -->
            <div class="dropdown">
                <button class="dropbtn">⚡ Quick Actions ▾</button>
                <div class="dropdown-content">
                    <!-- ADMIT CARD IS NOW HERE -->
                    <a href="student_admit_card.php">🎫 Admit Card</a>
                    <a href="student_leave.php">🔔 Apply Leave</a>
                    <a href="generate_id_card.php" target="_blank">🪪 View ID Card</a>
                    <a href="change_password.php">🔑 Change Password</a>
                    <button onclick="toggleHistory()">📜 View History</button>
                    <button onclick="downloadPDF()">📥 Download Report</button>
                </div>
            </div>

            <!-- Profile & Logout (Outside) -->
            <a href="profile.php" class="btn-action bg-gray">👤 Profile</a>
            <a href="logout.php" class="btn-action bg-red">Logout</a>
        </div>
    </div>

    <!-- 1. NOTICES -->
    <div class="notice-board">
        <h3>📢 Latest Notices</h3>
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

    <!-- 2. LIVE ATTENDANCE -->
    <div class="otp-section">
        <div>
            <h3 style="margin:0;">⚡ Live Attendance</h3>
            <span style="opacity:0.8; font-size:14px;">Enter the code from projector</span>
        </div>
        <form method="POST" style="display:flex; align-items:center;"><?php echo csrf_field(); ?>
            <input type="text" name="otp_code" class="otp-input" placeholder="000000" maxlength="6" required autocomplete="off">
            <button type="submit" name="submit_otp" class="btn-otp">Mark Present</button>
        </form>
    </div>
    <?php echo $otp_msg; ?>

    <!-- 3. BUNK PREDICTOR -->
    <div class="predictor-box">
        <div class="predictor-info">
            <h4>🔮 "Can I Bunk?" Calculator</h4>
            <p>Target is <b><?php echo h($criteria); ?>%</b>. Slide to see future impact.</p>
        </div>
        <div class="predictor-controls">
            <div class="range-label">
                <span>Bunk 0 classes</span>
                <span>Bunk 20 classes</span>
            </div>
            <input type="range" id="bunkSlider" min="0" max="20" value="0" oninput="calculatePrediction()">
            <div style="text-align:center; font-size:14px; margin-top:5px;">
                I plan to bunk <b id="bunkValue">0</b> classes
            </div>
        </div>
        <div class="result-box">
            <div class="result-label">Result</div>
            <div id="predictionResult" class="predictor-result">
                <?php echo h($overall_percent); ?>%
            </div>
        </div>
    </div>

    <!-- 4. STATS & CHART & SUBJECTS -->
    <div class="top-section">
        <div>
            <h3>📊 Performance Overview</h3>
            <div class="stats-container">
                <div class="stat-card <?php echo $overall_percent >= $criteria ? 'stat-good' : 'stat-bad'; ?>">
                    <div class="stat-number"><?php echo h($overall_percent); ?>%</div>
                    <div class="stat-label">Total Percentage</div>
                </div>
                <div class="stat-card" style="background: #ebf8ff; color: #2c5282;">
                    <div class="stat-number"><?php echo h($total_classes); ?></div>
                    <div class="stat-label">Total Classes Held</div>
                </div>
                <div class="stat-card" style="background: #f0fff4; color: #276749;">
                    <div class="stat-number"><?php echo h($days_present); ?></div>
                    <div class="stat-label">Classes Attended</div>
                </div>
            </div>
            
            <h3>📚 Subject Breakdown</h3>
            <div class="subject-grid">
                <?php foreach ($subject_stats as $sub) { ?>
                <div class="sub-card">
                    <div class="sub-name"><?php echo h($sub['name']); ?></div>
                    <div class="sub-percent <?php echo $sub['percent'] >= $criteria ? 'text-green' : 'text-red'; ?>">
                        <?php echo h($sub['percent']); ?>%
                    </div>
                    <div class="sub-detail" style="font-size:12px; color:#718096;"><?php echo h($sub['present']); ?> / <?php echo h($sub['total']); ?> Attended</div>
                </div>
                <?php } ?>
            </div>
        </div>
        <div class="chart-box">
            <canvas id="attendanceChart"></canvas>
        </div>
    </div>

    <!-- 5. DAILY ATTENDANCE (Single Day View) -->
    <h3>📅 Daily Attendance Log</h3>
    <div class="daily-view-container">
        <div class="daily-nav">
            <a href="?view_date=<?php echo h($prev_date); ?>" class="nav-btn">← Previous Day</a>
            <form method="GET" style="display:flex; align-items:center; gap:10px;">
                <span>Viewing:</span>
                <input type="date" name="view_date" value="<?php echo h($view_date); ?>" class="date-picker-input" onchange="this.form.submit()">
                <a href="student_dashboard.php" style="color:#a0aec0; text-decoration:none; font-size:12px; margin-left:5px;">(Jump to Today)</a>
            </form>
            <a href="?view_date=<?php echo h($next_date); ?>" class="nav-btn">Next Day →</a>
        </div>

        <table id="daily-table">
            <thead>
                <tr>
                    <th width="70%">Subject Name</th>
                    <th width="30%">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($daily_result->num_rows > 0): ?>
                    <?php while($row = $daily_result->fetch_assoc()) { 
                        $st = ucfirst($row['status']); 
                    ?>
                    <tr>
                        <td><b><?php echo htmlspecialchars($row['subject']); ?></b></td>
                        <td><span class="status-badge st-<?php echo h($st); ?>"><?php echo h($st); ?></span></td>
                    </tr>
                    <?php } ?>
                <?php else: ?>
                    <tr>
                        <td colspan="2" class="empty-row">
                            No attendance records for <b><?php echo date('d M Y', strtotime($view_date)); ?></b>.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- 6. MONTHLY HISTORY (Matrix View) - HIDDEN BY DEFAULT -->
    <div id="history-section" style="display:none; margin-top:40px; border-top:2px dashed #e2e8f0; padding-top:20px;">
        <h3>🗓️ Attendance History (Day Wise)</h3>
        <div class="matrix-container">
            <?php if(!empty($matrix_data)): ?>
            <table class="matrix-table" id="history-table">
                <thead>
                    <tr>
                        <th style="text-align:left; background:#2d3748; color:white;">Date</th>
                        <?php foreach($matrix_subjects as $sub) { echo "<th>".h($sub)."</th>"; } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($matrix_data as $date => $subjects) { ?>
                    <tr>
                        <td style="text-align:left; font-weight:bold; color:#4a5568;">
                            <?php echo date('d M', strtotime($date)); ?>
                        </td>
                        <?php foreach($matrix_subjects as $sub) { 
                            $status = $subjects[$sub] ?? '-';
                            $cellClass = 'cell-dash';
                            $display = '-';
                            
                            if($status == 'Present') { $cellClass='cell-P'; $display='P'; }
                            if($status == 'Absent')  { $cellClass='cell-A'; $display='A'; }
                            if($status == 'Leave')   { $cellClass='cell-L'; $display='L'; }
                            
                            echo "<td class='$cellClass'>$display</td>";
                        } ?>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
            <?php else: ?>
                <div style="padding:20px; text-align:center; color:#718096;">No history available yet.</div>
            <?php endif; ?>
        </div>
        <div style="margin-top:5px; font-size:12px; color:#718096;">
            <span class="cell-P" style="padding:2px 5px; border-radius:4px;">P</span> = Present &nbsp;
            <span class="cell-A" style="padding:2px 5px; border-radius:4px;">A</span> = Absent &nbsp;
            <span class="cell-L" style="padding:2px 5px; border-radius:4px;">L</span> = Leave
        </div>
    </div>

</div>

<script>
    // --- Toggle History Visibility ---
    function toggleHistory() {
        var x = document.getElementById("history-section");
        if (x.style.display === "none") {
            x.style.display = "block";
            // Scroll smoothly to history
            window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
        } else {
            x.style.display = "none";
        }
    }

    // --- CHART ---
    const ctx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Present', 'Absent', 'Leave'],
            datasets: [{
                data: [<?php echo h($days_present); ?>, <?php echo h($days_absent); ?>, <?php echo h($days_leave); ?>],
                backgroundColor: ['#38a169', '#e53e3e', '#d69e2e'],
                borderWidth: 0
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    // --- PREDICTOR LOGIC ---
    function calculatePrediction() {
        const bunk = parseInt(document.getElementById('bunkSlider').value);
        document.getElementById('bunkValue').innerText = bunk;
        
        const currentPresent = <?php echo h($days_present); ?>;
        const currentTotal = <?php echo h($effective_total); ?>;
        const criteria = <?php echo h($criteria); ?>;
        
        const newTotal = currentTotal + bunk;
        const newPercent = newTotal > 0 ? Math.round((currentPresent / newTotal) * 100) : 0;
        
        const resDiv = document.getElementById('predictionResult');
        resDiv.innerText = newPercent + "%";
        
        if (newPercent < criteria) {
            resDiv.style.color = "#feb2b2";
            resDiv.innerText += " ⚠️";
        } else {
            resDiv.style.color = "white";
        }
    }

    // --- PDF ---
    function downloadPDF() {
        if (!window.jspdf) { alert("Error: PDF Library not loaded."); return; }
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF();
        doc.setFontSize(22); doc.text("Student Attendance Report", 14, 20);
        doc.setFontSize(12); doc.text(<?php echo json_encode("Name: ".$name, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>, 14, 30);
        doc.text("Overall Score: <?php echo h($overall_percent); ?>% (Target: <?php echo h($criteria); ?>%)", 14, 36);
        
        // Add History Table to PDF (Show it temporarily for PDF generation if hidden)
        doc.text("Attendance History:", 14, 50);
        
        // We use a specific ID for the table now
        doc.autoTable({ html: '#history-table', startY: 55, theme: 'grid', headStyles: { fillColor: [66, 153, 225] } });
        doc.save('Full_Attendance_Report.pdf');
    }
</script>
</body>
</html>