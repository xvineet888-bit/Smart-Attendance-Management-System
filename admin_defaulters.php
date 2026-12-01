<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
confirm_mutation(['alert_student']);

// Check Admin Role
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') { 
    header("Location: login.php"); 
    exit(); 
}

// --- 1. FETCH CRITERIA FROM SETTINGS ---
$criteria = 75; // Default fallback
$check_table = $conn->query("SHOW TABLES LIKE 'settings'");
if ($check_table && $check_table->num_rows > 0) {
    $criteria_q = $conn->query("SELECT setting_value FROM settings WHERE setting_key='attendance_target'");
    if ($criteria_q && $criteria_q->num_rows > 0) {
        $criteria = intval($criteria_q->fetch_assoc()['setting_value']);
    }
}

// --- 2. SEND ALERT (Mock Functionality) ---
if (isset($_GET['alert_student'])) {
    $s_id = $_GET['alert_student'];
    // In a real app, send email/SMS here.
    echo "<script>alert('⚠️ Email delivery is not configured; no alert was sent.'); window.location.href='admin_defaulters.php';</script>";
}

// --- 3. FETCH AVAILABLE BRANCHES ---
$branches_q = $conn->query("SELECT DISTINCT branch FROM users WHERE role='student' AND branch IS NOT NULL AND branch != '' ORDER BY branch");

// --- 4. CALCULATE DEFAULTERS ---
$selected_branch = $_GET['branch'] ?? 'all';

// Build Query based on filter
$sql = "SELECT id, name, roll_no, email, branch FROM users WHERE role='student'";
if ($selected_branch != 'all') {
    $sql .= " AND branch = '".$conn->real_escape_string($selected_branch)."'";
}
$sql .= " ORDER BY branch, roll_no";

$students = $conn->query($sql);
$defaulters = [];

if ($students) {
    while ($student = $students->fetch_assoc()) {
        $sid = $student['id'];
        
        // Calculate Attendance Stats (Matching Student Dashboard Logic)
        $stats = $conn->query("
            SELECT 
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent
            FROM attendance 
            WHERE student_id='$sid'
        ");
        
        $data = $stats->fetch_assoc();
        $present = intval($data['present']);
        $absent = intval($data['absent']);
        $total = $present + $absent; // Effective classes held
        
        $percent = 0;
        if ($total > 0) {
            $percent = round(($present / $total) * 100);
        } else {
            // If no classes recorded yet, assume 100% to avoid flagging everyone at semester start
            $percent = 100; 
        }
        
        // Compare with Admin Criteria
        if ($percent < $criteria && $total > 0) {
            $student['percent'] = $percent;
            $student['attended'] = $present;
            $student['total'] = $total;
            $defaulters[] = $student;
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Defaulters List</title>
    <style>
        /* Modern Reset & Base */
        body { font-family: 'Segoe UI', 'Roboto', sans-serif; background-color: #f3f4f6; padding: 40px; margin: 0; color: #1f2937; }
        
        /* Main Card */
        .container { 
            max-width: 1100px; 
            margin: 0 auto; 
            background: white; 
            border-radius: 16px; 
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        /* Header Section */
        .header { 
            background: linear-gradient(to right, #ffffff, #f9fafb);
            padding: 25px 30px; 
            border-bottom: 1px solid #e5e7eb; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            flex-wrap: wrap; 
            gap: 20px;
        }
        
        .header-left h2 { margin: 0; font-size: 24px; font-weight: 800; color: #111827; display: flex; align-items: center; gap: 10px; }
        .header-left p { margin: 5px 0 0; color: #6b7280; font-size: 14px; }
        
        /* Controls Toolbar */
        .controls { display: flex; align-items: center; gap: 12px; background: #f3f4f6; padding: 5px; border-radius: 8px; }
        
        /* Inputs & Buttons */
        .filter-form { display: flex; gap: 8px; }
        .branch-select { 
            padding: 8px 12px; 
            border: 1px solid #d1d5db; 
            border-radius: 6px; 
            font-size: 14px; 
            color: #374151; 
            outline: none; 
            cursor: pointer;
            transition: border-color 0.2s;
        }
        .branch-select:focus { border-color: #3b82f6; }
        
        .btn-filter { 
            background: #3b82f6; 
            color: white; 
            border: none; 
            padding: 8px 16px; 
            border-radius: 6px; 
            font-weight: 600; 
            cursor: pointer; 
            transition: background 0.2s;
        }
        .btn-filter:hover { background: #2563eb; }
        
        .btn-back { 
            text-decoration: none; 
            color: #4b5563; 
            background: white; 
            padding: 8px 16px; 
            border-radius: 6px; 
            font-weight: 600; 
            border: 1px solid #d1d5db; 
            transition: all 0.2s; 
            display: inline-flex;
            align-items: center;
        }
        .btn-back:hover { background: #f9fafb; color: #111827; border-color: #9ca3af; }

        /* Criteria Badge */
        .criteria-badge { 
            display: inline-flex;
            align-items: center;
            background: #fee2e2; 
            color: #991b1b; 
            padding: 6px 12px; 
            border-radius: 9999px; 
            font-weight: 700; 
            font-size: 13px; 
            border: 1px solid #fecaca;
        }

        /* Modern Table */
        .table-responsive { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 600px; }
        
        th { 
            background: #f9fafb; 
            text-align: left; 
            padding: 16px 24px; 
            color: #4b5563; 
            font-size: 12px; 
            font-weight: 700; 
            text-transform: uppercase; 
            letter-spacing: 0.05em;
            border-bottom: 1px solid #e5e7eb;
        }
        
        td { 
            padding: 16px 24px; 
            border-bottom: 1px solid #f3f4f6; 
            color: #1f2937; 
            font-size: 14px;
            vertical-align: middle;
        }
        
        tr:last-child td { border-bottom: none; }
        tr:hover td { background-color: #f9fafb; }
        
        /* Table Elements */
        .branch-tag { 
            background: #e5e7eb; 
            padding: 4px 10px; 
            border-radius: 12px; 
            font-size: 11px; 
            font-weight: 700; 
            color: #374151; 
            text-transform: uppercase;
        }
        
        .attendance-stat { display: flex; align-items: center; gap: 10px; }
        .percent-red { 
            color: #dc2626; 
            font-weight: 800; 
            background: #fef2f2; 
            padding: 4px 8px; 
            border-radius: 6px; 
            font-size: 14px;
        }
        .attendance-detail { font-size: 12px; color: #6b7280; }

        /* Action Button */
        .btn-alert { 
            text-decoration: none; 
            background: #fff; 
            color: #dc2626; 
            border: 1px solid #fecaca;
            padding: 6px 12px; 
            border-radius: 6px; 
            font-size: 12px; 
            font-weight: 700; 
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-alert:hover { background: #fee2e2; border-color: #dc2626; }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 60px 20px; color: #6b7280; }
        .empty-icon { font-size: 40px; margin-bottom: 15px; display: block; opacity: 0.5; }
        .empty-text { font-size: 16px; margin: 0; }
        
        @media (max-width: 768px) {
            body { padding: 20px 10px; }
            .header { flex-direction: column; align-items: stretch; gap: 15px; }
            .controls { flex-direction: column; width: 100%; box-sizing: border-box; }
            .filter-form { width: 100%; }
            .branch-select { flex: 1; }
            .btn-back { justify-content: center; width: 100%; box-sizing: border-box; }
        }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<div class="container">
    <div class="header">
        <div class="header-left">
            <h2>⚠️ Defaulters List <span class="criteria-badge">Below <?php echo h($criteria); ?>%</span></h2>
            <p>Students requiring attendance improvement alerts.</p>
        </div>
        
        <div class="controls">
            <!-- BRANCH FILTER -->
            <form method="GET" class="filter-form">
                <select name="branch" class="branch-select">
                    <option value="all">All Sections</option>
                    <?php 
                    if ($branches_q) {
                        $branches_q->data_seek(0); // Reset pointer if reused
                        while($b = $branches_q->fetch_assoc()) {
                            $sel = ($selected_branch == $b['branch']) ? 'selected' : '';
                            echo "<option value='".$b['branch']."' $sel>".$b['branch']."</option>";
                        }
                    }
                    ?>
                </select>
                <button type="submit" class="btn-filter">Filter</button>
            </form>

            <a href="admin_dashboard.php" class="btn-back">← Dashboard</a>
        </div>
    </div>

    <?php if (count($defaulters) > 0): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Roll Number</th>
                        <th>Student Name</th>
                        <th>Class Section</th>
                        <th>Attendance Status</th>
                        <th style="text-align:center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($defaulters as $d): ?>
                    <tr>
                        <td style="font-family: monospace; font-weight: 700; color: #374151; font-size: 14px;">
                            <?php echo htmlspecialchars($d['roll_no']); ?>
                        </td>
                        <td>
                            <div style="font-weight: 600;"><?php echo htmlspecialchars($d['name']); ?></div>
                            <div style="font-size: 12px; color: #9ca3af;"><?php echo htmlspecialchars($d['email']); ?></div>
                        </td>
                        <td><span class="branch-tag"><?php echo htmlspecialchars($d['branch']); ?></span></td>
                        <td>
                            <div class="attendance-stat">
                                <span class="percent-red"><?php echo h($d['percent']); ?>%</span>
                                <span class="attendance-detail">
                                    (<?php echo h($d['attended']); ?>/<?php echo h($d['total']); ?>)
                                </span>
                            </div>
                        </td>
                        <td style="text-align:center;">
                            <a href="?alert_student=<?php echo h($d['id']); ?>" class="btn-alert" onclick="return confirm('Send warning email to <?php echo h($d['name']); ?>?');">
                                📢 Send Alert
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <span class="empty-icon">🎉</span>
            <h3 style="color: #111827; margin: 10px 0;">No Defaulters Found!</h3>
            <p class="empty-text">
                <?php if($selected_branch != 'all'): ?>
                    Great job! No students in <b><?php echo htmlspecialchars($selected_branch); ?></b> are below <?php echo h($criteria); ?>%.
                <?php else: ?>
                    All students are maintaining attendance above the <?php echo h($criteria); ?>% criteria.
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>
</div>

</body>
</html>