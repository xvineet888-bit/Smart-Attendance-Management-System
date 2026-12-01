<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
confirm_mutation(['action']);

// Auth Check
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'teacher') { 
    header("Location: login.php"); 
    exit(); 
}

// --- FILTER VARIABLES ---
$month = max(1,min(12,(int)($_GET['month'] ?? date('m'))));
$year = max(2000,min(2100,(int)($_GET['year'] ?? date('Y'))));
$branch = isset($_GET['branch']) ? $_GET['branch'] : '';
$subject = isset($_GET['subject']) ? $_GET['subject'] : '';
$edit_mode = isset($_GET['edit']) && $_GET['edit'] == '1';

// --- 1. HANDLE ATTENDANCE TOGGLE (Only works if action set) ---
if (isset($_GET['action']) && $_GET['action'] == 'toggle') {
    $sid = intval($_GET['sid']);
    $date = $_GET['date'];
    $sub = $_GET['subject'];
    if (!valid_date($date) || $date > date('Y-m-d')) exit('Invalid date');
    $q=$conn->prepare("SELECT id FROM users WHERE id=? AND role='student' AND branch=?");$q->bind_param('is',$sid,$branch);$q->execute();if(!$q->get_result()->num_rows) exit('Invalid student');
    
    // Check existing status
    $check = $conn->prepare("SELECT status FROM attendance WHERE student_id=? AND date=? AND subject=?");
    $check->bind_param("iss", $sid, $date, $sub);
    $check->execute();
    $res = $check->get_result();
    
    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $new_status = ($row['status'] == 'Present') ? 'Absent' : 'Present';
        $update = $conn->prepare("UPDATE attendance SET status=? WHERE student_id=? AND date=? AND subject=?");
        $update->bind_param("siss", $new_status, $sid, $date, $sub);
        $update->execute();
    } else {
        $insert = $conn->prepare("INSERT INTO attendance (student_id, date, subject, status) VALUES (?, ?, ?, 'Present')");
        $insert->bind_param("iss", $sid, $date, $sub);
        $insert->execute();
    }
    
    // Redirect keeping edit mode ON
    $redirect_url = "teacher_view_register.php?month=$month&year=$year&branch=$branch&subject=$subject&edit=1";
    header("Location: " . $redirect_url);
    exit();
}

// --- 3. FETCH DATA ---
$students = [];
$attendance_data = [];
$days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);

if ($branch && $subject) {
    $s_query = $conn->prepare("SELECT id, name, roll_no FROM users WHERE role='student' AND branch=? ORDER BY roll_no");
    $s_query->bind_param("s", $branch);
    $s_query->execute();
    $students_res = $s_query->get_result();
    
    while ($row = $students_res->fetch_assoc()) {
        $students[] = $row;
    }

    $start_date = "$year-$month-01";
    $end_date = "$year-$month-$days_in_month";
    
    $att_sql = "SELECT student_id, DAY(date) as day, status 
                FROM attendance 
                WHERE subject = ? 
                AND date BETWEEN ? AND ? 
                AND student_id IN (SELECT id FROM users WHERE branch=?)";
                
    $att_stmt = $conn->prepare($att_sql);
    $att_stmt->bind_param("ssss", $subject, $start_date, $end_date, $branch);
    $att_stmt->execute();
    $att_res = $att_stmt->get_result();
    
    while ($row = $att_res->fetch_assoc()) {
        $attendance_data[$row['student_id']][$row['day']] = $row['status'];
    }
}

// Dropdowns Data
$subjects_list = $conn->query("SELECT name FROM subjects ORDER BY name");
$branches_list = $conn->query("SELECT DISTINCT branch FROM users WHERE role='student' AND branch IS NOT NULL ORDER BY branch");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Monthly Register</title>
    <style>
        body { font-family: 'Inter', 'Segoe UI', sans-serif; background: #f3f4f6; padding: 40px; color: #1f2937; }
        .container { max-width: 1400px; margin: auto; background: white; padding: 0; border-radius: 16px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); overflow: hidden; }
        
        /* Header */
        .header { background: #fff; padding: 25px 30px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; }
        h2 { margin: 0; color: #111827; font-size: 24px; font-weight: 800; }
        
        .btn-back { text-decoration: none; color: #4b5563; background: white; padding: 8px 16px; border-radius: 8px; font-weight: 600; border: 1px solid #d1d5db; transition: 0.2s; }
        .btn-back:hover { background: #f9fafb; border-color: #9ca3af; }

        /* Controls */
        .controls-area { padding: 20px 30px; background: #f9fafb; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 20px; }
        
        .filter-form { display: flex; gap: 15px; flex-wrap: wrap; }
        .filter-group { display: flex; flex-direction: column; gap: 5px; }
        .filter-group label { font-size: 12px; font-weight: 700; color: #6b7280; text-transform: uppercase; }
        select, input { padding: 8px 12px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 14px; min-width: 130px; outline: none; transition: 0.2s; }
        select:focus, input:focus { border-color: #3b82f6; ring: 2px solid #3b82f6; }
        
        .btn-load { background: #3b82f6; color: white; border: none; padding: 10px 20px; border-radius: 6px; font-weight: 600; cursor: pointer; height: 38px; align-self: flex-end; transition: 0.2s; }
        .btn-load:hover { background: #2563eb; }

        .edit-controls { display: flex; align-items: flex-end; }
        .btn-edit { text-decoration: none; background: #10b981; color: white; padding: 10px 20px; border-radius: 6px; font-weight: 600; font-size: 14px; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .btn-edit:hover { background: #059669; transform: translateY(-1px); }
        
        .btn-stop-edit { text-decoration: none; background: #ef4444; color: white; padding: 10px 20px; border-radius: 6px; font-weight: 600; font-size: 14px; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; animation: pulse 2s infinite; }
        .btn-stop-edit:hover { background: #dc2626; }

        /* Table */
        .table-wrapper { overflow-x: auto; max-height: 700px; position: relative; }
        table { border-collapse: separate; border-spacing: 0; width: 100%; font-size: 13px; }
        
        th, td { padding: 10px; border-bottom: 1px solid #e5e7eb; border-right: 1px solid #f3f4f6; text-align: center; white-space: nowrap; }
        
        thead th { position: sticky; top: 0; background: #f9fafb; z-index: 20; color: #4b5563; font-weight: 700; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px; padding: 12px 5px; }
        thead th:first-child { left: 0; z-index: 30; background: #f3f4f6; border-right: 2px solid #e5e7eb; min-width: 220px; text-align: left; padding-left: 20px; }
        
        tbody td:first-child { position: sticky; left: 0; background: white; z-index: 10; text-align: left; padding-left: 20px; border-right: 2px solid #e5e7eb; }
        
        /* Interactive Cells */
        .status-badge { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 6px; font-weight: 700; font-size: 12px; transition: all 0.1s; }
        
        .mode-view .status-badge { cursor: default; }
        .mode-edit .status-badge { cursor: pointer; transform: scale(1); box-shadow: 0 1px 2px rgba(0,0,0,0.1); }
        .mode-edit .status-badge:hover { transform: scale(1.1); }
        .mode-edit td:hover { background-color: #f0fdf4; } /* Subtle highlight row/cell on hover in edit mode */

        .badge-p { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .badge-a { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .badge-e { background: transparent; color: #d1d5db; font-weight: normal; }
        .mode-edit .badge-e { background: #f3f4f6; border: 1px dashed #d1d5db; color: #9ca3af; }
        .mode-edit .badge-e:hover { background: #e5e7eb; color: #374151; border-style: solid; }

        /* Summary */
        .col-sum { font-weight: 700; background: #f9fafb; font-size: 13px; }
        .col-sum.p { color: #059669; }
        .col-sum.a { color: #dc2626; }
        .col-perc { background: #eff6ff; color: #2563eb; font-weight: 800; }

        /* Animation */
        @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.4); } 70% { box-shadow: 0 0 0 6px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }
        
        .empty-state { text-align: center; padding: 80px 20px; color: #9ca3af; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<div class="container">
    <!-- Header -->
    <div class="header">
        <h2>📝 Attendance Register</h2>
        <a href="teacher_dashboard.php" class="btn-back">← Dashboard</a>
    </div>

    <!-- Controls -->
    <div class="controls-area">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label>Branch</label>
                <select name="branch" required>
                    <option value="">Select Class...</option>
                    <?php while($b = $branches_list->fetch_assoc()) { 
                        $sel = ($branch == $b['branch']) ? 'selected' : '';
                        echo "<option value='".h($b['branch'])."' $sel>".h($b['branch'])."</option>";
                    } ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Subject</label>
                <select name="subject" required>
                    <option value="">Select Subject...</option>
                    <?php while($s = $subjects_list->fetch_assoc()) { 
                        $sel = ($subject == $s['name']) ? 'selected' : '';
                        echo "<option value='".h($s['name'])."' $sel>".h($s['name'])."</option>";
                    } ?>
                </select>
            </div>
            <div class="filter-group">
                <label>Month & Year</label>
                <div style="display:flex; gap:5px;">
                    <select name="month" style="width:110px;">
                        <?php 
                        for($m=1; $m<=12; $m++) {
                            $m_padded = str_pad($m, 2, "0", STR_PAD_LEFT);
                            $m_name = date('M', mktime(0, 0, 0, $m, 10));
                            $sel = ($month == $m_padded) ? 'selected' : '';
                            echo "<option value='$m_padded' $sel>$m_name</option>";
                        }
                        ?>
                    </select>
                    <input type="number" name="year" value="<?php echo h($year); ?>" min="2020" max="2030" style="width:80px;">
                </div>
            </div>
            <button type="submit" class="btn-load">Load Data</button>
        </form>

        <div class="edit-controls">
            <?php 
            // Generate link to toggle edit mode, preserving filters
            $base_url = "?branch=$branch&subject=$subject&month=$month&year=$year";
            if ($edit_mode) {
                echo "<a href='$base_url' class='btn-stop-edit'>❌ Stop Editing</a>";
            } elseif ($branch && $subject) {
                echo "<a href='$base_url&edit=1' class='btn-edit'>✏️ Edit Mode</a>";
            }
            ?>
        </div>
    </div>

    <!-- Data Grid -->
    <?php if ($branch && $subject && !empty($students)): ?>
        <div class="table-wrapper <?php echo $edit_mode ? 'mode-edit' : 'mode-view'; ?>">
            <table>
                <thead>
                    <tr>
                        <th>Student Details</th>
                        <?php for($d=1; $d<=$days_in_month; $d++): ?>
                            <th><?php echo h($d); ?></th>
                        <?php endfor; ?>
                        <th class="col-sum">P</th>
                        <th class="col-sum">A</th>
                        <th class="col-perc">%</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $stu): 
                        $sid = $stu['id'];
                        $total_p = 0;
                        $total_a = 0;
                    ?>
                    <tr>
                        <td>
                            <div style="font-weight:700; color:#111827;"><?php echo htmlspecialchars($stu['name']); ?></div>
                            <div style="font-size:11px; color:#6b7280; font-family:monospace;"><?php echo h($stu['roll_no']); ?></div>
                        </td>
                        
                        <?php for($d=1; $d<=$days_in_month; $d++): 
                            $status = $attendance_data[$sid][$d] ?? '-';
                            $badge_class = 'badge-e';
                            $content = '•';
                            
                            if ($status == 'Present') { $badge_class = 'badge-p'; $content = 'P'; $total_p++; }
                            if ($status == 'Absent')  { $badge_class = 'badge-a'; $content = 'A'; $total_a++; }
                            
                            // Edit Mode: Link to Toggle. View Mode: Static Span.
                            if ($edit_mode) {
                                $full_date = "$year-$month-" . str_pad($d, 2, "0", STR_PAD_LEFT);
                                $toggle_url = h('?'.http_build_query(['action'=>'toggle','sid'=>$sid,'date'=>$full_date,'subject'=>$subject,'branch'=>$branch,'month'=>$month,'year'=>$year,'edit'=>1]));
                                echo "<td><a href='$toggle_url' class='status-badge $badge_class' title='Click to Toggle'>$content</a></td>";
                            } else {
                                echo "<td><span class='status-badge $badge_class'>$content</span></td>";
                            }
                        ?>
                        <?php endfor; ?>

                        <!-- Row Summaries -->
                        <?php 
                            $total_classes = $total_p + $total_a;
                            $perc = ($total_classes > 0) ? round(($total_p / $total_classes) * 100) : 0;
                        ?>
                        <td class="col-sum p"><?php echo h($total_p); ?></td>
                        <td class="col-sum a"><?php echo h($total_a); ?></td>
                        <td class="col-perc"><?php echo h($perc); ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($branch && $subject): ?>
        <div class="empty-state">
            <div style="font-size:40px; margin-bottom:10px;">📂</div>
            No students found in <b><?php echo htmlspecialchars($branch); ?></b>.
        </div>
    <?php else: ?>
        <div class="empty-state">
            <div style="font-size:40px; margin-bottom:10px;">👆</div>
            Select <b>Branch</b> and <b>Subject</b> to load the register.
        </div>
    <?php endif; ?>

</div>

</body>
</html>