<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';


// --- TIMEZONE FIX ---
date_default_timezone_set('Asia/Kolkata');

// Auth Check
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'teacher') { 
    header("Location: login.php"); 
    exit(); 
}

// --- HANDLE ACTIONS (Approve / Reject) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['id'])) {
    $action = $_POST['action']; // 'Approved' or 'Rejected'
    $req_id = intval($_POST['id']);

    if (in_array($action, ['Approved', 'Rejected'])) {
        $stmt = $conn->prepare("UPDATE leave_requests SET status=? WHERE id=? AND status='Pending'");
        $stmt->bind_param("si", $action, $req_id);
        $stmt->execute();
        
        // Redirect to avoid re-submission on refresh
        header("Location: teacher_leave.php");
        exit();
    }
}

// --- FETCH PENDING REQUESTS ---
// Joins with 'users' table to get Student Name and Roll No
$pending_sql = "SELECT lr.*, u.name, u.roll_no, u.branch 
                FROM leave_requests lr 
                JOIN users u ON lr.student_id = u.id 
                WHERE lr.status = 'Pending' 
                ORDER BY lr.start_date ASC";
$pending_res = $conn->query($pending_sql);

// --- FETCH HISTORY (Last 20) ---
$history_sql = "SELECT lr.*, u.name, u.branch 
                FROM leave_requests lr 
                JOIN users u ON lr.student_id = u.id 
                WHERE lr.status != 'Pending' 
                ORDER BY lr.id DESC LIMIT 20";
$history_res = $conn->query($history_sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Leave Requests</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f7fafc; padding: 40px; }
        .container { max-width: 1000px; margin: auto; }
        
        /* Header */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        h2 { color: #2d3748; margin: 0; }
        .btn-back { text-decoration: none; color: #4a5568; background: white; padding: 10px 20px; border-radius: 6px; font-weight: bold; border: 1px solid #cbd5e0; transition: all 0.2s; }
        .btn-back:hover { background: #e2e8f0; }

        /* Request Card */
        .req-card { background: white; border-radius: 12px; padding: 25px; margin-bottom: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-left: 5px solid #4299e1; transition: transform 0.2s; }
        .req-card:hover { transform: translateY(-2px); box-shadow: 0 8px 15px rgba(0,0,0,0.05); }

        .req-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px; }
        .student-info h3 { margin: 0; color: #2d3748; font-size: 18px; }
        .student-info p { margin: 5px 0 0; color: #718096; font-size: 14px; }
        .badge { background: #ebf8ff; color: #2b6cb0; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: bold; }

        .req-body { display: flex; gap: 20px; margin-bottom: 20px; color: #4a5568; font-size: 15px; }
        .date-box { background: #f7fafc; padding: 10px; border-radius: 8px; border: 1px solid #edf2f7; min-width: 150px; }
        .reason-box { flex: 1; background: #fffaf0; padding: 10px; border-radius: 8px; border: 1px solid #feebc8; color: #744210; }

        /* Actions */
        .actions { display: flex; gap: 10px; align-items: center; border-top: 1px solid #edf2f7; padding-top: 15px; }
        .btn-approve { text-decoration: none; background: #48bb78; color: white; padding: 8px 20px; border-radius: 6px; font-weight: bold; font-size: 14px; }
        .btn-reject { text-decoration: none; background: #e53e3e; color: white; padding: 8px 20px; border-radius: 6px; font-weight: bold; font-size: 14px; }
        .btn-doc { text-decoration: none; background: #3182ce; color: white; padding: 8px 15px; border-radius: 6px; font-weight: bold; font-size: 14px; display: inline-flex; align-items: center; gap: 5px; }
        .btn-approve:hover { background: #38a169; }
        .btn-reject:hover { background: #c53030; }

        /* History Table */
        .history-section { margin-top: 50px; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        th { background: #edf2f7; color: #4a5568; padding: 12px; text-align: left; font-size: 14px; }
        td { padding: 12px; border-bottom: 1px solid #edf2f7; color: #2d3748; font-size: 14px; }
        .st-Approved { color: #38a169; font-weight: bold; }
        .st-Rejected { color: #e53e3e; font-weight: bold; }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
<link rel="stylesheet" href="assets/proof-preview.css?v=1">
<script src="assets/proof-preview.js?v=1" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

<div class="container">
    <div class="header">
        <h2>🔔 Leave Approvals</h2>
        <a href="teacher_dashboard.php" class="btn-back">← Dashboard</a>
    </div>

    <!-- PENDING REQUESTS -->
    <?php if ($pending_res->num_rows > 0): ?>
        <?php while($row = $pending_res->fetch_assoc()) { 
            // Calculate duration
            $d1 = new DateTime($row['start_date']);
            $d2 = new DateTime($row['end_date']);
            $interval = $d1->diff($d2);
            $days = $interval->days + 1;
        ?>
        <div class="req-card">
            <div class="req-header">
                <div class="student-info">
                    <h3><?php echo htmlspecialchars($row['name']); ?></h3>
                    <p>Roll No: <b><?php echo htmlspecialchars($row['roll_no']); ?></b> | Class: <?php echo htmlspecialchars($row['branch']); ?></p>
                </div>
                <span class="badge"><?php echo h($days); ?> Days Leave</span>
            </div>

            <div class="req-body">
                <div class="date-box">
                    <div style="font-size:12px; color:#718096; margin-bottom:4px;">DURATION</div>
                    <b><?php echo date('d M', strtotime($row['start_date'])); ?></b> 
                    <span style="color:#cbd5e0;">to</span> 
                    <b><?php echo date('d M', strtotime($row['end_date'])); ?></b>
                </div>
                <div class="reason-box">
                    <div style="font-size:12px; opacity:0.7; margin-bottom:4px;">REASON</div>
                    <?php echo htmlspecialchars($row['reason']); ?>
                </div>
            </div>

            <div class="actions">
                <?php if (!empty($row['document_path'])): ?>
                    <a href="<?php echo 'proof.php?id='.(int)$row['id']; ?>" target="_blank" class="btn-doc">📄 View Proof</a>
                <?php else: ?>
                    <span style="font-size:13px; color:#a0aec0; margin-right:10px;">No Proof Attached</span>
                <?php endif; ?>

                <div style="margin-left:auto; display:flex; gap:10px;">
                    <form method="post" action="teacher_leave.php" style="margin:0;display:inline-flex" onsubmit="return confirm('Reject this leave request?');"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo h($row['id']); ?>"><button type="submit" name="action" value="Rejected" class="btn-reject" style="border:0;cursor:pointer">Reject</button></form>
                    <form method="post" action="teacher_leave.php" style="margin:0;display:inline-flex" onsubmit="return confirm('Approve this leave request?');"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo h($row['id']); ?>"><button type="submit" name="action" value="Approved" class="btn-approve" style="border:0;cursor:pointer">Approve</button></form>
                </div>
            </div>
        </div>
        <?php } ?>
    <?php else: ?>
        <div style="text-align:center; padding:50px; background:white; border-radius:12px; color:#a0aec0;">
            <h3>✅ All Caught Up!</h3>
            <p>No pending leave requests at the moment.</p>
        </div>
    <?php endif; ?>

    <!-- HISTORY SECTION -->
    <div class="history-section">
        <h3 style="color:#4a5568; border-bottom:2px solid #edf2f7; padding-bottom:10px;">📜 Recent History</h3>
        <table>
            <thead>
                <tr>
                    <th>Student Name</th>
                    <th>Dates</th>
                    <th>Reason</th>
                    <th>Proof</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if($history_res->num_rows > 0): ?>
                    <?php while($h = $history_res->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($h['name']); ?></td>
                        <td>
                            <?php echo date('d M', strtotime($h['start_date'])); ?> - 
                            <?php echo date('d M', strtotime($h['end_date'])); ?>
                        </td>
                        <td><?php echo htmlspecialchars($h['reason']); ?></td>
                        <td>
                            <?php if(!empty($h['document_path'])): ?>
                                <a href="<?php echo 'proof.php?id='.(int)$h['id']; ?>" target="_blank" style="color:#3182ce; text-decoration:none;">📄 View</a>
                            <?php else: ?>
                                <span style="color:#cbd5e0;">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="st-<?php echo h($h['status']); ?>"><?php echo h($h['status']); ?></td>
                    </tr>
                    <?php } ?>
                <?php else: ?>
                    <tr><td colspan="5" style="text-align:center; padding:20px; color:#a0aec0;">No history available.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>