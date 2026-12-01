<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
confirm_mutation(['delete', 'del_sub', 'delete_notice']);

// Check Admin Role
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') { 
    header("Location: login.php"); 
    exit(); 
}

// --- DATABASE AUTO-FIX (Create Settings Table) ---
$conn->query("CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) UNIQUE,
    setting_value VARCHAR(255)
)");

// Insert default '75' if missing
$check_set = $conn->query("SELECT * FROM settings WHERE setting_key='attendance_target'");
if ($check_set->num_rows == 0) {
    $conn->query("INSERT INTO settings (setting_key, setting_value) VALUES ('attendance_target', '75')");
}
// ------------------------------------------------

// 1. UPDATE CRITERIA
if (isset($_POST['update_criteria'])) {
    $target = intval($_POST['target_percent']);
    if ($target > 0 && $target <= 100) {
        $conn->query("UPDATE settings SET setting_value='$target' WHERE setting_key='attendance_target'");
        echo "<script>alert('Criteria Updated to $target%'); window.location.href='admin_dashboard.php';</script>";
    }
}

// 2. DELETE USER
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    if ($id === (int)$_SESSION['user_id']) exit('Cannot delete yourself');
    $conn->query("DELETE FROM leave_requests WHERE student_id=$id");
    $conn->query("DELETE FROM attendance WHERE student_id='$id'");
    $conn->query("DELETE FROM users WHERE id='$id'");
    header("Location: admin_dashboard.php");
    exit();
}

// 3. DELETE SUBJECT
if (isset($_GET['del_sub'])) {
    $sid = (int)$_GET['del_sub'];
    $conn->query("DELETE FROM exam_schedule WHERE subject_id=$sid");
    $conn->query("DELETE FROM subjects WHERE id='$sid'");
    header("Location: admin_dashboard.php");
    exit();
}

// 4. ADD SUBJECT
if (isset($_POST['add_subject'])) {
    $sub = trim($_POST['subject_name']);
    if (!empty($sub)) {
        $stmt = $conn->prepare("INSERT IGNORE INTO subjects (name) VALUES (?)");
        $stmt->bind_param("s", $sub);
        if ($stmt->execute()) {
             echo "<script>alert('Subject Added!'); window.location.href='admin_dashboard.php';</script>";
        }
    }
}

// 5. POST NOTICE
if (isset($_POST['post_notice'])) {
    $title = $_POST['notice_title'];
    $msg = $_POST['notice_msg'];
    $date = date('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO notices (title, message, date) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $title, $msg, $date);
    if ($stmt->execute()) echo "<script>alert('Notice Posted!');</script>";
}

// 6. BULK IMPORT
if (isset($_POST['import_csv'])) {
    $fileName = $_FILES['csv_file']['tmp_name'];
    if ($_FILES['csv_file']['size'] > 0) {
        $file = fopen($fileName, "r");
        fgetcsv($file); // Skip header
        $count = 0;
         
        while (($column = fgetcsv($file, 10000, ",")) !== FALSE) {
            $roll = $column[0] ?? ''; 
            $name = $column[1] ?? ''; 
            $email = $column[2] ?? ''; 
            $branch = $column[3] ?? '';
            
            if (!empty($name) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $default_pass = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT IGNORE INTO users (roll_no, name, email, branch, password, role) VALUES (?, ?, ?, ?, ?, 'student')");
                $stmt->bind_param("sssss", $roll, $name, $email, $branch, $default_pass);
                if($stmt->execute()) $count += $stmt->affected_rows;
            }
        }
        echo "<script>alert('Imported $count students. They must request a password reset.');</script>";
    }
}

// 7. ADD SINGLE USER
if (isset($_POST['add_single'])) {
    $name = $_POST['name']; 
    $email = $_POST['email']; 
    $pass = $_POST['password']; 
    $role = $_POST['role'];
    $branch = ($role == 'student') ? $_POST['branch'] : NULL; 
    $roll = ($role == 'student') ? $_POST['roll_no'] : NULL; 
    if (!in_array($role, ['student','teacher'], true) || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($pass)<12) exit('Invalid user details or password shorter than 12 characters');
    $hashed_pass = password_hash($pass, PASSWORD_DEFAULT);
    
    $check = $conn->prepare("SELECT id FROM users WHERE email=?");
    $check->bind_param("s", $email);
    $check->execute();
    if($check->get_result()->num_rows > 0) {
        echo "<script>alert('Error: Email already exists!');</script>";
    } else {
        $stmt = $conn->prepare("INSERT INTO users (roll_no, name, email, branch, password, role) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $roll, $name, $email, $branch, $hashed_pass, $role);
        $stmt->execute();
        echo "<script>alert('User Created!');</script>";
    }
}

// Delete notice
if (isset($_GET['delete_notice'])) {
    $nid = (int)$_GET['delete_notice'];
    $conn->query("DELETE FROM notices WHERE id='$nid'");
    header("Location: admin_dashboard.php");
    exit();
}

// QUERIES
$students_list = $conn->query("SELECT * FROM users WHERE role='student' ORDER BY branch, roll_no");
$teachers_list = $conn->query("SELECT * FROM users WHERE role='teacher' ORDER BY name");
$notices_list = $conn->query("SELECT * FROM notices ORDER BY created_at DESC");
$subjects_list = $conn->query("SELECT * FROM subjects ORDER BY name");

// Fetch Current Criteria
$criteria_q = $conn->query("SELECT setting_value FROM settings WHERE setting_key='attendance_target'");
$current_criteria = ($criteria_q->num_rows > 0) ? $criteria_q->fetch_assoc()['setting_value'] : 75;
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin Dashboard</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; padding: 30px; }
        .container { max-width: 1300px; margin: auto; display: grid; grid-template-columns: 1fr 2fr; gap: 30px; }
        .card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; border: 1px solid #edf2f7; }
        
        h2 { margin-top: 0; color: #1a202c; font-size: 18px; border-bottom: 2px solid #edf2f7; padding-bottom: 10px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        
        input, select, textarea { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #cbd5e0; border-radius: 6px; box-sizing: border-box; font-size: 14px; }
        input:focus, select:focus, textarea:focus { border-color: #3182ce; outline: none; box-shadow: 0 0 0 3px rgba(49, 130, 206, 0.1); }
        button { width: 100%; padding: 10px; border: none; cursor: pointer; font-weight: bold; border-radius: 6px; transition: opacity 0.2s; }
        button:hover { opacity: 0.9; }
        
        .subject-form { display: flex; gap: 10px; margin-bottom: 20px; }
        .subject-form input { margin-bottom: 0; flex: 1; }
        .subject-form button { width: auto; padding: 0 20px; background: #805ad5; color: white; white-space: nowrap; }
        
        .tags-container { display: flex; flex-wrap: wrap; gap: 8px; }
        .sub-tag { display: inline-flex; align-items: center; background: #f3e8ff; color: #553c9a; padding: 6px 12px; border-radius: 20px; font-size: 13px; font-weight: 500; border: 1px solid #d6bcfa; }
        .sub-del { margin-left: 8px; color: #9f7aea; text-decoration: none; font-weight: bold; width: 18px; height: 18px; display: flex; align-items: center; justify-content: center; border-radius: 50%; transition: all 0.2s; }
        .sub-del:hover { background: #e53e3e; color: white; }

        .notice-list { list-style: none; padding: 0; max-height: 200px; overflow-y: auto; }
        .notice-item { padding: 12px; border-bottom: 1px solid #f7fafc; background: #fdfdfd; border-radius: 6px; margin-bottom: 8px; border: 1px solid #eee; }
        .notice-title { font-weight: 600; color: #2d3748; display: flex; justify-content: space-between; }
        .del-notice { color: #e53e3e; text-decoration: none; font-size: 16px; font-weight: bold; line-height: 1; }
        
        /* HEADER STYLES UPDATED */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; background: white; padding: 20px 30px; border-radius: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .header h1 { margin: 0; font-size: 24px; color: #2d3748; }
        
        /* Nav Links Container - One Line */
        .nav-links { display: flex; align-items: center; gap: 10px; }
        .btn-link { padding: 8px 16px; border-radius: 6px; text-decoration: none; font-weight: 600; color: white; font-size: 14px; display: inline-block; white-space: nowrap; transition: transform 0.2s; }
        .btn-link:hover { transform: translateY(-1px); }
        
        .btn-logout { background: #e53e3e; }
        .btn-analytics { background: #805ad5; }
        .btn-defaulter { background: #d69e2e; }
        .btn-exam { background: #3182ce; }
        .btn-profile { background: #4a5568; }

        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; padding: 12px; background: #f7fafc; color: #718096; border-bottom: 2px solid #edf2f7; font-weight: 600; }
        td { padding: 12px; border-bottom: 1px solid #edf2f7; color: #4a5568; }
        .branch-tag { background: #e2e8f0; padding: 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 700; color: #4a5568; }
        
        .upload-area { border: 2px dashed #4299e1; background: #ebf8ff; padding: 20px; border-radius: 8px; text-align: center; color: #2b6cb0; }
        input[type="file"] { border: none; padding: 10px 0; background: transparent; }
        
        @media (max-width: 900px) { 
            .container { grid-template-columns: 1fr; } 
            .header { flex-direction: column; gap: 15px; }
            .nav-links { flex-wrap: wrap; justify-content: center; }
        }
    </style>
    <script>
        function toggleBranch() {
            var role = document.getElementById("roleSelect").value;
            document.getElementById("branchField").style.display = (role === 'student') ? "block" : "none";
        }
    </script>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="assets/ui.css?v=4">
<script src="assets/ui.js?v=4" defer></script>
</head>
<body data-ui-role="<?php echo htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
    <div class="header">
        <h1>🎓 Admin Panel</h1>
        <div class="nav-links">
            <a href="admin_exams.php" class="btn-link btn-exam">📝 Exams</a>
            <a href="admin_analytics.php" class="btn-link btn-analytics">📊 Analytics</a>
            <a href="admin_defaulters.php" class="btn-link btn-defaulter">⚠️ Defaulters</a>
            <a href="profile.php" class="btn-link btn-profile">👤 Profile</a>
            <a href="logout.php" class="btn-link btn-logout">Logout</a>
        </div>
    </div>

    <div class="container">
        <!-- LEFT COLUMN -->
        <div>
            <!-- NEW: ATTENDANCE SETTINGS -->
            <div class="card" style="border-top: 4px solid #3182ce;">
                <h2>⚙️ System Settings</h2>
                <form method="POST" style="display:flex; align-items:flex-end; gap:10px;"><?php echo csrf_field(); ?>
                    <div style="flex:1;">
                        <label style="font-size:12px; font-weight:bold; color:#4a5568;">Required Attendance (%)</label>
                        <input type="number" name="target_percent" value="<?php echo h($current_criteria); ?>" min="1" max="100" style="margin-bottom:0;" required>
                    </div>
                    <button type="submit" name="update_criteria" style="background:#3182ce; width:auto;">Update</button>
                </form>
            </div>

            <!-- MANAGE SUBJECTS -->
            <div class="card" style="border-top: 4px solid #805ad5;">
                <h2>📚 Manage Subjects</h2>
                <form method="POST" class="subject-form"><?php echo csrf_field(); ?>
                    <input type="text" name="subject_name" placeholder="Enter new subject name..." required>
                    <button type="submit" name="add_subject">Add</button>
                </form>
                
                <div class="tags-container">
                    <?php 
                    if ($subjects_list && $subjects_list->num_rows > 0) {
                        $subjects_list->data_seek(0);
                        while($s = $subjects_list->fetch_assoc()) { 
                            echo "<div class='sub-tag'>" . htmlspecialchars($s['name']) . 
                                 " <a href='?del_sub=".$s['id']."' class='sub-del' onclick=\"return confirm('Delete subject?');\">✕</a></div>"; 
                        }
                    } else {
                        echo "<p style='color:#a0aec0; font-size:13px; font-style:italic;'>No subjects added yet.</p>";
                    }
                    ?>
                </div>
            </div>

            <!-- POST NOTICE -->
            <div class="card" style="border-top: 4px solid #ed8936;">
                <h2>📢 Manage Notices</h2>
                <form method="POST"><?php echo csrf_field(); ?>
                    <input type="text" name="notice_title" placeholder="Notice Title" required>
                    <textarea name="notice_msg" rows="3" placeholder="Type notice message here..." required></textarea>
                    <button type="submit" name="post_notice" style="background:#ed8936;">Post Notice</button>
                </form>
                <div class="notice-list">
                    <?php 
                    if ($notices_list && $notices_list->num_rows > 0) {
                        while($n = $notices_list->fetch_assoc()) { ?>
                        <div class="notice-item">
                            <div class="notice-title">
                                <span><?php echo htmlspecialchars($n['title']); ?></span>
                                <a href="?delete_notice=<?php echo h($n['id']); ?>" class="del-notice" onclick="return confirm('Delete notice?');">×</a>
                            </div>
                            <div style="color:#718096; margin-top:4px; font-size:13px;"><?php echo nl2br(htmlspecialchars($n['message'])); ?></div>
                            <div style="color:#a0aec0; font-size:11px; margin-top:4px;"><?php echo h($n['date']); ?></div>
                        </div>
                    <?php } 
                    } else {
                        echo "<p style='color:#a0aec0; font-size:13px; text-align:center;'>No notices posted.</p>";
                    }
                    ?>
                </div>
            </div>

            <!-- BULK UPLOAD -->
            <div class="card" style="border-top: 4px solid #38a169;">
                <h2>📂 Bulk Import</h2>
                <form method="POST" enctype="multipart/form-data"><?php echo csrf_field(); ?>
                    <div class="upload-area">
                        <p style="margin:0 0 10px 0; font-weight:bold;">Upload CSV File</p>
                        <p style="font-size:12px; margin:0 0 15px 0; color:#4a5568;">(Format: Roll No, Name, Email, Branch)</p>
                        <input type="file" name="csv_file" accept=".csv" required>
                    </div>
                    <button type="submit" name="import_csv" style="background:#38a169; margin-top:15px;">Import CSV</button>
                </form>
            </div>
            
            <!-- ADD USER -->
            <div class="card" style="border-top: 4px solid #3182ce;">
                <h2>➕ Add Single User</h2>
                <form method="POST"><?php echo csrf_field(); ?>
                    <input type="text" name="name" placeholder="Full Name" required>
                    <input type="email" name="email" placeholder="Email Address" required>
                    <input type="text" name="password" placeholder="Password" required>
                    <select name="role" id="roleSelect" onchange="toggleBranch()">
                        <option value="student">Student</option>
                        <option value="teacher">Teacher</option>
                        <option value="admin">Admin</option>
                    </select>
                    <div id="branchField">
                        <input type="text" name="roll_no" placeholder="Roll No (Required for Students)">
                        <select name="branch">
                            <option value="">Select Branch...</option>
                            <option value="CSE-A">CSE-A</option>
                            <option value="CSE-B">CSE-B</option>
                            <option value="CSE-C">CSE-C</option>
                            <option value="CSE-H">CSE-H</option>
                        </select>
                    </div>
                    <button type="submit" name="add_single" style="background:#3182ce;">Create Account</button>
                </form>
            </div>
        </div>

        <!-- RIGHT COLUMN -->
        <div>
            <!-- TEACHER DB -->
            <div class="card">
                <h2>👨‍🏫 Teacher Database</h2>
                <div style="overflow-x:auto;">
                    <table>
                        <thead><tr><th>Name</th><th>Email</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php 
                            if ($teachers_list) {
                                while($row = $teachers_list->fetch_assoc()) { ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                                    <td>
                                        <?php if($row['email'] != 'admin@test.com') { ?>
                                            <a href="?delete=<?php echo h($row['id']); ?>" onclick="return confirm('Delete teacher?');" style="color:red; font-weight:bold; text-decoration:none;">Delete</a>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } 
                            } ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- STUDENT DB -->
            <div class="card">
                <h2>👥 Student Database</h2>
                <div style="overflow-x:auto; max-height:600px;">
                    <table>
                        <thead><tr><th>Roll</th><th>Name</th><th>Branch</th><th>Email</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php 
                            if ($students_list) {
                                while($row = $students_list->fetch_assoc()) { ?>
                                <tr>
                                    <td><small style="font-weight:bold;"><?php echo htmlspecialchars($row['roll_no']); ?></small></td>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td><span class='branch-tag'><?php echo htmlspecialchars($row['branch']); ?></span></td>
                                    <td><small><?php echo htmlspecialchars($row['email']); ?></small></td>
                                    <td><a href="?delete=<?php echo h($row['id']); ?>" onclick="return confirm('Delete student?');" style="color:red; font-weight:bold; text-decoration:none;">Delete</a></td>
                                </tr>
                            <?php } 
                            } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>