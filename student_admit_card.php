<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';

// Auth Check
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'student') { 
    header("Location: login.php"); 
    exit(); 
}

$id = $_SESSION['user_id'];

// --- 1. GET STUDENT DETAILS ---
$student = $conn->query("SELECT * FROM users WHERE id='$id'")->fetch_assoc();

// --- 2. CHECK ELIGIBILITY ---
// Get Criteria
$criteria_q = $conn->query("SELECT setting_value FROM settings WHERE setting_key='attendance_target'");
$criteria = ($criteria_q && $criteria_q->num_rows > 0) ? intval($criteria_q->fetch_assoc()['setting_value']) : 75;

// Calculate Attendance
$stats = $conn->query("SELECT 
    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent
    FROM attendance WHERE student_id='$id'")->fetch_assoc();

$total = $stats['present'] + $stats['absent'];
$percent = ($total > 0) ? round(($stats['present'] / $total) * 100) : 0;

$is_eligible = ($percent >= $criteria);

// --- 3. CHECK IF PUBLISHED ---
$is_published = $conn->query("SELECT setting_value FROM settings WHERE setting_key='admit_card_published'")->fetch_assoc()['setting_value'];

// --- 4. FETCH EXAM SCHEDULE ---
$schedule_res = $conn->query("
    SELECT s.name, e.exam_date, e.time_slot 
    FROM subjects s 
    JOIN exam_schedule e ON s.id = e.subject_id 
    ORDER BY e.exam_date ASC
");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admit Card</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #555; padding: 40px; }
        
        .paper { 
            max-width: 800px; margin: auto; background: white; padding: 40px; 
            border: 1px solid #ccc; box-shadow: 0 0 20px rgba(0,0,0,0.5); position: relative;
        }
        
        /* Header */
        .uni-header { text-align: center; border-bottom: 2px solid #000; padding-bottom: 20px; margin-bottom: 30px; }
        .uni-header h1 { margin: 0; text-transform: uppercase; font-size: 28px; letter-spacing: 1px; }
        .uni-header p { margin: 5px 0 0; font-size: 14px; font-weight: bold; }

        /* Student Info Grid */
        .info-grid { display: grid; grid-template-columns: 3fr 1fr; gap: 20px; margin-bottom: 30px; }
        .info-table td { padding: 8px 0; font-size: 15px; }
        .label { font-weight: bold; width: 120px; display: inline-block; }
        
        .photo-box { 
            width: 130px; height: 150px; border: 2px solid #000; 
            display: flex; align-items: center; justify-content: center; font-size: 12px; color: #666; 
        }
        .photo-img { width: 100%; height: 100%; object-fit: cover; }

        /* Schedule Table */
        .schedule-table { width: 100%; border-collapse: collapse; border: 1px solid #000; margin-bottom: 30px; }
        .schedule-table th { background: #eee; border: 1px solid #000; padding: 10px; text-align: left; }
        .schedule-table td { border: 1px solid #000; padding: 10px; }

        /* Footer */
        .footer { display: flex; justify-content: space-between; margin-top: 60px; font-weight: bold; }
        
        /* Alerts */
        .alert-box { max-width: 600px; margin: 100px auto; background: white; padding: 40px; text-align: center; border-radius: 10px; }
        .alert-icon { font-size: 50px; display: block; margin-bottom: 20px; }
        
        .btn-print { position: fixed; bottom: 30px; right: 30px; background: #3182ce; color: white; padding: 15px 30px; border-radius: 50px; text-decoration: none; font-weight: bold; box-shadow: 0 4px 15px rgba(0,0,0,0.3); }
        .btn-home { position: fixed; top: 30px; left: 30px; background: white; color: #333; padding: 10px 20px; border-radius: 50px; text-decoration: none; font-weight: bold; box-shadow: 0 2px 10px rgba(0,0,0,0.2); }
    </style>
</head>
<body>

<a href="student_dashboard.php" class="btn-home" data-html2canvas-ignore="true">← Dashboard</a>

<?php if ($is_published != '1'): ?>
    <!-- CASE 1: Not Published -->
    <div class="alert-box">
        <span class="alert-icon">🔒</span>
        <h2>Admit Cards Not Released</h2>
        <p>The administration has not published the admit cards yet.<br>Please check back later.</p>
    </div>

<?php elseif (!$is_eligible): ?>
    <!-- CASE 2: Detained -->
    <div class="alert-box" style="border-top: 5px solid #e53e3e;">
        <span class="alert-icon">⚠️</span>
        <h2 style="color:#e53e3e;">Not Eligible</h2>
        <p>Your attendance is <b><?php echo h($percent); ?>%</b> (Required: <?php echo h($criteria); ?>%).</p>
        <p>You have been detained from the exams.<br>Please contact the Dean's office immediately.</p>
    </div>

<?php else: ?>
    <!-- CASE 3: Show Card -->
    <div class="paper" id="admitCard">
        <div class="uni-header">
            <h1>Techno India NJR Institute</h1>
            <p>ADMIT CARD - END SEMESTER EXAMINATION 2026</p>
        </div>

        <div class="info-grid">
            <table class="info-table">
                <tr><td><span class="label">Name:</span> <?php echo htmlspecialchars($student['name']); ?></td></tr>
                <tr><td><span class="label">Roll No:</span> <b><?php echo htmlspecialchars($student['roll_no']); ?></b></td></tr>
                <tr><td><span class="label">Branch:</span> <?php echo htmlspecialchars($student['branch']); ?></td></tr>
                <tr><td><span class="label">Attendance:</span> <?php echo h($percent); ?>% (Eligible)</td></tr>
            </table>
            <div class="photo-box">
                <?php if($student['avatar']): ?>
                    <img src="avatar.php?file=<?php echo h(rawurlencode($student['avatar'])); ?>" class="photo-img">
                <?php else: ?>
                    No Photo
                <?php endif; ?>
            </div>
        </div>

        <table class="schedule-table">
            <thead>
                <tr>
                    <th>Exam Date</th>
                    <th>Time</th>
                    <th>Subject</th>
                </tr>
            </thead>
            <tbody>
                <?php while($row = $schedule_res->fetch_assoc()) { 
                    $time_display = ($row['time_slot'] == 'Morning') ? "10:00 AM - 11:30 AM" : "02:00 PM - 03:30 PM";
                ?>
                <tr>
                    <td><?php echo date('d M Y', strtotime($row['exam_date'])); ?></td>
                    <td><?php echo h($time_display); ?></td>
                    <td><b><?php echo htmlspecialchars($row['name']); ?></b></td>
                </tr>
                <?php } ?>
            </tbody>
        </table>

        <div class="footer">
            <div>____________________<br>Student Signature</div>
            <div>____________________<br>Controller of Exams</div>
        </div>
    </div>

    <a href="#" onclick="downloadPDF()" class="btn-print" data-html2canvas-ignore="true">🖨️ Download PDF</a>

    <script>
        function downloadPDF() {
            const element = document.getElementById('admitCard');
            const opt = {
                margin: 10,
                filename: <?php echo json_encode('Admit_Card_'.$student['roll_no'].'.pdf', JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
            };
            html2pdf().set(opt).from(element).save();
        }
    </script>
<?php endif; ?>

</body>
</html>