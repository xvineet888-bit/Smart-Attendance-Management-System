<?php
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'student') { header("Location: login.php"); exit(); }

$id = $_SESSION['user_id'];

// Fetch Student Details
$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$name = $user['name'];
$roll = $user['roll_no'];
$branch = $user['branch']; // Section
$email = $user['email'];
$avatar = $user['avatar'] ? "avatar.php?file=".rawurlencode($user['avatar']) : "assets/default.svg";

// QR Code Data (Roll Number)
$qr_data = "Student ID: ".(int)$id;
$qr_api = "assets/default.svg";
?>

<!DOCTYPE html>
<html>
<head>
    <title>Digital ID Card</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #e2e8f0; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        
        .id-card {
            background: white;
            width: 350px;
            height: 600px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
            position: relative;
            text-align: center;
            border: 1px solid #ddd;
        }

        /* Header Design */
        .header { background: linear-gradient(135deg, #1a202c 0%, #2d3748 100%); height: 120px; position: relative; }
        .logo-text { color: white; font-weight: bold; font-size: 18px; padding-top: 20px; letter-spacing: 1px; }
        .college-name { color: #cbd5e0; font-size: 12px; margin-top: 5px; }

        /* Photo */
        .photo-box {
            width: 120px; height: 120px;
            background: white;
            border-radius: 50%;
            padding: 5px;
            position: absolute;
            top: 60px; left: 50%;
            transform: translateX(-50%);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }
        .photo-box img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; border: 3px solid #e2e8f0; }

        /* Details */
        .content { margin-top: 70px; padding: 20px; }
        .name { font-size: 22px; font-weight: 800; color: #2d3748; margin: 0; }
        .role { color: #718096; font-size: 14px; font-weight: bold; text-transform: uppercase; margin-top: 5px; }
        
        .info-grid { margin-top: 20px; text-align: left; background: #f7fafc; padding: 15px; border-radius: 8px; }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 13px; border-bottom: 1px dashed #e2e8f0; padding-bottom: 5px; }
        .info-label { font-weight: bold; color: #4a5568; }
        .info-val { color: #2d3748; }

        /* QR Code */
        .qr-box { margin-top: 15px; margin-bottom: 30px; }
        .qr-box img { width: 80px; height: 80px; }
        
        .footer { background: #2d3748; color: white; padding: 10px; font-size: 10px; position: absolute; bottom: 0; width: 100%; box-sizing: border-box; }

        /* Buttons */
        .btn-print { position: fixed; top: 20px; right: 20px; background: #3182ce; color: white; padding: 10px 20px; border: none; border-radius: 5px; font-weight: bold; cursor: pointer; text-decoration: none; box-shadow: 0 4px 10px rgba(0,0,0,0.2); }
        .btn-print:hover { background: #2c5282; }

        .btn-back { position: fixed; top: 20px; left: 20px; background: #718096; color: white; padding: 10px 20px; border: none; border-radius: 5px; font-weight: bold; cursor: pointer; text-decoration: none; box-shadow: 0 4px 10px rgba(0,0,0,0.2); }
        .btn-back:hover { background: #4a5568; }
        
        @media print {
            body { background: white; }
            .btn-print, .btn-back { display: none; }
            .id-card { box-shadow: none; border: 1px solid #000; }
        }
    </style>
</head>
<body>

    <a href="student_dashboard.php" class="btn-back">← Dashboard</a>
    <a href="#" onclick="window.print()" class="btn-print">🖨️ Print ID Card</a>

    <div class="id-card">
        <div class="header">
            <div class="logo-text">COLLEGE ERP</div>
            <div class="college-name">Department of Computer Science</div>
        </div>

        <div class="photo-box">
            <img src="<?php echo h($avatar); ?>" onerror="this.src='assets/default.svg'">
        </div>

        <div class="content">
            <h1 class="name"><?php echo h($name); ?></h1>
            <div class="role">Student</div>

            <div class="info-grid">
                <div class="info-row">
                    <span class="info-label">Roll No:</span>
                    <span class="info-val"><?php echo h($roll); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Section:</span>
                    <span class="info-val"><?php echo h($branch); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email:</span>
                    <span class="info-val" style="font-size:11px;"><?php echo h($email); ?></span>
                </div>
                <div class="info-row" style="border:none;">
                    <span class="info-label">Validity:</span>
                    <span class="info-val">2023 - 2027</span>
                </div>
            </div>

            <div class="qr-box">
                <div id="local-qr"></div><span>Student ID: <?php echo h($id); ?></span>
                <p style="font-size:10px; color:#aaa; margin-top:5px; margin-bottom: 0;">Scan to Verify</p>
            </div>
        </div>

        <div class="footer">
            Property of Galgotias College of Engineering & Technology
        </div>
    </div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>if(window.QRCode) new QRCode(document.getElementById("local-qr"), {text: <?php echo json_encode($qr_data); ?>,width:100,height:100});</script></body>
</html>