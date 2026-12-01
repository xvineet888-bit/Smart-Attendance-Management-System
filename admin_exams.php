<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
confirm_mutation(['action']);

// Auth Check
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') { 
    header("Location: login.php"); 
    exit(); 
}

// --- 1. AUTO-FIX DATABASE ---
// Create exam_schedule table
$conn->query("CREATE TABLE IF NOT EXISTS exam_schedule (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_id INT UNIQUE,
    exam_date DATE,
    time_slot VARCHAR(20)
)");

// Create setting for publishing status
$check_pub = $conn->query("SELECT * FROM settings WHERE setting_key='admit_card_published'");
if ($check_pub->num_rows == 0) {
    $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('admit_card_published', '0')");
}
// ----------------------------

// --- 2. HANDLE ACTIONS ---

// A. Publish / Unpublish
if (isset($_GET['action'])) {
    $val = ($_GET['action'] == 'publish') ? '1' : '0';
    $conn->query("UPDATE settings SET setting_value='$val' WHERE setting_key='admit_card_published'");
    header("Location: admin_exams.php");
    exit();
}

// B. Save Schedule
if (isset($_POST['save_schedule'])) {
    $dates = $_POST['date'];
    $slots = $_POST['slot'];
    
    foreach ($dates as $sub_id => $date) {
        $slot = $slots[$sub_id];
        // Insert or Update
        $stmt = $conn->prepare("INSERT INTO exam_schedule (subject_id, exam_date, time_slot) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE exam_date=?, time_slot=?");
        $stmt->bind_param("issss", $sub_id, $date, $slot, $date, $slot);
        $stmt->execute();
    }
    echo "<script>alert('✅ Schedule Saved Successfully!'); window.location.href='admin_exams.php';</script>";
}

// --- 3. FETCH DATA ---
$subjects = $conn->query("SELECT s.id, s.name, e.exam_date, e.time_slot FROM subjects s LEFT JOIN exam_schedule e ON s.id = e.subject_id ORDER BY s.name");

// Get Publish Status
$is_published = $conn->query("SELECT setting_value FROM settings WHERE setting_key='admit_card_published'")->fetch_assoc()['setting_value'];

// Get Attendance Criteria (for display)
$criteria = $conn->query("SELECT setting_value FROM settings WHERE setting_key='attendance_target'")->fetch_assoc()['setting_value'];
?>

<!DOCTYPE html>
<html>
<head>
    <title>Exam Management</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; padding: 40px; }
        .container { max-width: 900px; margin: auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
        
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; border-bottom: 2px solid #edf2f7; padding-bottom: 20px; }
        h2 { margin: 0; color: #2d3748; }
        .btn-back { text-decoration: none; color: #4a5568; background: white; padding: 8px 15px; border-radius: 6px; font-weight: bold; border: 1px solid #cbd5e0; }

        /* Publish Status Box */
        .status-box { background: #ebf8ff; padding: 20px; border-radius: 8px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center; border: 1px solid #bee3f8; }
        .st-active { color: #2f855a; font-weight: bold; }
        .st-inactive { color: #c53030; font-weight: bold; }
        
        .btn-pub { padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: bold; color: white; transition: 0.2s; }
        .bg-green { background: #38a169; } .bg-green:hover { background: #2f855a; }
        .bg-red { background: #e53e3e; } .bg-red:hover { background: #c53030; }

        /* Scheduler Table */
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 12px; background: #f7fafc; color: #4a5568; border-bottom: 2px solid #edf2f7; }
        td { padding: 12px; border-bottom: 1px solid #edf2f7; }
        
        input[type="date"], select { padding: 8px; border: 1px solid #cbd5e0; border-radius: 5px; width: 100%; box-sizing: border-box; }
        
        .btn-save { background: #3182ce; color: white; border: none; padding: 12px 25px; border-radius: 6px; font-weight: bold; cursor: pointer; float: right; margin-top: 20px; }
        .btn-save:hover { background: #2b6cb0; }

        /* Auto-Fill Controls */
        .auto-fill { background: #f7fafc; padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; border: 1px dashed #cbd5e0; }
    </style>
    
    <script>
        function autoFillDates() {
            let startDateStr = document.getElementById('start_picker').value;
            if (!startDateStr) { alert("Please pick a start date first!"); return; }
            
            let currentDate = new Date(startDateStr);
            const rows = document.querySelectorAll('.schedule-row');
            
            rows.forEach((row, index) => {
                // Logic: One Day Gap means +2 days for next exam
                // Exam 1: Start Date
                // Exam 2: Start + 2 days
                // Exam 3: Start + 4 days
                
                let examDate = new Date(currentDate);
                examDate.setDate(currentDate.getDate() + (index * 2));
                
                // Format YYYY-MM-DD
                let isoDate = examDate.toISOString().split('T')[0];
                
                // Set Date Input
                row.querySelector('input[type="date"]').value = isoDate;
                
                // Default to Morning Slot
                row.querySelector('select').value = "Morning";
            });
        }
    </script>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<div class="container">
    <div class="header">
        <div>
            <h2>📝 Exam Controller</h2>
            <p style="margin:5px 0 0; color:#718096;">Criteria: Must be > <?php echo h($criteria); ?>%</p>
        </div>
        <a href="admin_dashboard.php" class="btn-back">← Dashboard</a>
    </div>

    <!-- PUBLISH STATUS -->
    <div class="status-box">
        <div>
            Status: 
            <?php if($is_published == '1'): ?>
                <span class="st-active">● PUBLISHED (Visible to Students)</span>
            <?php else: ?>
                <span class="st-inactive">● HIDDEN (Draft Mode)</span>
            <?php endif; ?>
        </div>
        
        <?php if($is_published == '1'): ?>
            <a href="?action=unpublish" class="btn-pub bg-red">Unpublish Cards</a>
        <?php else: ?>
            <a href="?action=publish" class="btn-pub bg-green">Publish Admit Cards</a>
        <?php endif; ?>
    </div>

    <!-- AUTO FILLER -->
    <div class="auto-fill">
        <strong>⚡ Auto-Scheduler:</strong>
        <input type="date" id="start_picker" style="width:auto;">
        <button type="button" onclick="autoFillDates()" style="background:#805ad5; color:white; border:none; padding:8px 15px; border-radius:5px; cursor:pointer;">Generate Dates (1 Day Gap)</button>
    </div>

    <!-- SCHEDULE FORM -->
    <form method="POST"><?php echo csrf_field(); ?>
        <table>
            <thead>
                <tr>
                    <th width="40%">Subject Name</th>
                    <th width="30%">Exam Date</th>
                    <th width="30%">Time Slot</th>
                </tr>
            </thead>
            <tbody>
                <?php while($s = $subjects->fetch_assoc()) { 
                    $sid = $s['id'];
                    $date_val = $s['exam_date'];
                    $slot_val = $s['time_slot'];
                ?>
                <tr class="schedule-row">
                    <td><b><?php echo htmlspecialchars($s['name']); ?></b></td>
                    <td>
                        <input type="date" name="date[<?php echo h($sid); ?>]" value="<?php echo h($date_val); ?>" required>
                    </td>
                    <td>
                        <select name="slot[<?php echo h($sid); ?>]">
                            <option value="Morning" <?php if($slot_val=='Morning') echo 'selected'; ?>>Morning (10 - 11:30)</option>
                            <option value="Evening" <?php if($slot_val=='Evening') echo 'selected'; ?>>Evening (02 - 03:30)</option>
                        </select>
                    </td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
        <button type="submit" name="save_schedule" class="btn-save">Save Schedule</button>
    </form>
</div>

</body>
</html>