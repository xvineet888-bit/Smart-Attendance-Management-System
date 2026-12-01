<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';

// Auth Check
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'student') { 
    header("Location: login.php"); 
    exit(); 
}

$id = $_SESSION['user_id'];
$msg = "";

// --- HANDLE LEAVE SUBMISSION ---
if (isset($_POST['apply_leave'])) {
    $start = $_POST['start_date'];
    $end = $_POST['end_date'];
    $reason = trim($_POST['reason']);
    $doc_path = NULL; // Default is null if no file

    if (!valid_date($start) || !valid_date($end) || $end < $start || $reason === '' || strlen($reason)>255) $msg='Invalid dates or reason.';
    if (isset($_FILES['proof_doc']) && $_FILES['proof_doc']['error'] !== UPLOAD_ERR_NO_FILE && !$msg) {
        try { $doc_path=store_upload($_FILES['proof_doc'], true); } catch (RuntimeException $e) { $msg='Invalid proof document.'; }
    }
    // 2. Insert into DB if no upload errors
    if (empty($msg) || strpos($msg, 'success') !== false) {
        // Use Prepared Statements for security
        $stmt = $conn->prepare("INSERT INTO leave_requests (student_id, start_date, end_date, reason, status, document_path) VALUES (?, ?, ?, ?, 'Pending', ?)");
        $stmt->bind_param("issss", $id, $start, $end, $reason, $doc_path);
        
        if ($stmt->execute()) {
            $msg = "<div class='alert success'>✅ Leave Application Submitted Successfully!</div>";
        } else {
            $msg = "<div class='alert error'>❌ Database Error: </div>";
        }
    }
}

// --- FETCH HISTORY ---
// Ensure 'created_at' column exists or remove it from query if your table doesn't have it
$history = $conn->query("SELECT * FROM leave_requests WHERE student_id='$id' ORDER BY start_date DESC");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Apply Leave</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f0f4f8; padding: 40px; }
        .container { max-width: 800px; margin: auto; }
        
        /* Header & Nav */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        h2 { color: #2d3748; margin: 0; }
        .btn-back { text-decoration: none; color: #4a5568; background: white; padding: 8px 15px; border-radius: 6px; font-weight: bold; border: 1px solid #cbd5e0; }
        .btn-back:hover { background: #e2e8f0; }

        /* Card Styles */
        .card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 30px; }
        
        /* Form Elements */
        label { display: block; font-weight: bold; color: #4a5568; margin-bottom: 8px; margin-top: 15px; }
        input[type="date"], textarea, input[type="file"] { width: 100%; padding: 10px; border: 1px solid #cbd5e0; border-radius: 6px; box-sizing: border-box; font-family: inherit; }
        textarea { height: 100px; resize: vertical; }
        
        .file-hint { font-size: 12px; color: #718096; margin-top: 5px; }
        
        button { background: #ed8936; color: white; border: none; padding: 12px 25px; border-radius: 6px; font-weight: bold; cursor: pointer; margin-top: 20px; width: 100%; font-size: 16px; transition: background 0.2s; }
        button:hover { background: #dd6b20; }

        /* Alerts */
        .alert { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-weight: bold; }
        .success { background: #c6f6d5; color: #22543d; border: 1px solid #9ae6b4; }
        .error { background: #fed7d7; color: #822727; border: 1px solid #feb2b2; }

        /* Table */
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background: #f7fafc; text-align: left; padding: 12px; color: #4a5568; border-bottom: 2px solid #edf2f7; }
        td { padding: 12px; border-bottom: 1px solid #edf2f7; color: #2d3748; }
        .status-Pending { color: #d69e2e; font-weight: bold; }
        .status-Approved { color: #38a169; font-weight: bold; }
        .status-Rejected { color: #e53e3e; font-weight: bold; }
        .doc-link { text-decoration: none; color: #3182ce; font-size: 13px; font-weight: bold; }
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
        <h2>🔔 Apply for Leave</h2>
        <a href="student_dashboard.php" class="btn-back">← Back to Dashboard</a>
    </div>

    <?php echo $msg; ?>

    <!-- LEAVE FORM -->
    <div class="card">
        <form method="POST" enctype="multipart/form-data"><?php echo csrf_field(); ?>
            <div style="display: flex; gap: 20px;">
                <div style="flex:1;">
                    <label>From Date</label>
                    <input type="date" name="start_date" required min="<?php echo date('Y-m-d'); ?>">
                </div>
                <div style="flex:1;">
                    <label>To Date</label>
                    <input type="date" name="end_date" required min="<?php echo date('Y-m-d'); ?>">
                </div>
            </div>

            <label>Reason for Leave</label>
            <textarea name="reason" placeholder="Explain why you need leave..." required></textarea>

            <label>Attach Proof (Optional)</label>
            <!-- File Input -->
            <input type="file" name="proof_doc" accept=".pdf,.jpg,.jpeg,.png">
            <div class="file-hint">Accepted formats: JPG, PNG, PDF (Max 5MB)</div>

            <button type="submit" name="apply_leave">Submit Application</button>
        </form>
    </div>

    <!-- HISTORY -->
    <h3>📅 Leave History</h3>
    <div class="card" style="padding: 0; overflow: hidden;">
        <table>
            <thead>
                <tr>
                    <th>Dates</th>
                    <th>Reason</th>
                    <th>Document</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($history->num_rows > 0): ?>
                    <?php while($row = $history->fetch_assoc()) { ?>
                    <tr>
                        <td>
                            <?php echo date('d M', strtotime($row['start_date'])); ?> 
                            <span style="color:#cbd5e0;">to</span> 
                            <?php echo date('d M', strtotime($row['end_date'])); ?>
                        </td>
                        <td><?php echo htmlspecialchars($row['reason']); ?></td>
                        <td>
                            <?php if (!empty($row['document_path'])): ?>
                                <a href="<?php echo 'proof.php?id='.(int)$row['id']; ?>" target="_blank" class="doc-link">📄 View</a>
                            <?php else: ?>
                                <span style="color:#cbd5e0;">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="status-<?php echo h($row['status']); ?>">
                            <?php echo h($row['status']); ?>
                        </td>
                    </tr>
                    <?php } ?>
                <?php else: ?>
                    <tr><td colspan="4" style="text-align:center; padding: 20px; color: #a0aec0;">No leave applications yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>