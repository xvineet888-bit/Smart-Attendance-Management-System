<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
 $production = getenv('APP_ENV') === 'production';
 $host = getenv('DB_HOST'); $user = getenv('DB_USER');
 $password = getenv('DB_PASSWORD'); $database = getenv('DB_NAME');
 if ($production && (!$host || !$user || strtolower($user) === 'root' || $password === false || $password === '' || !$database)) {
     throw new RuntimeException('Production database configuration is required.');
 }
 $conn = new mysqli($host ?: '127.0.0.1', $user ?: 'root', $password === false ? '' : $password, $database ?: 'attendance_db');
 $conn->set_charset('utf8mb4'); $conn->query("SET time_zone = '+05:30'");
} catch (Throwable $e) { error_log($e->getMessage()); http_response_code(503); exit('Database unavailable. Check installation settings.'); }
if (!empty($_SESSION['user_id'])) {
 $q=$conn->prepare('SELECT name,role FROM users WHERE id=?');$q->bind_param('i',$_SESSION['user_id']);$q->execute();$u=$q->get_result()->fetch_assoc();
 if(!$u){session_destroy();header('Location: login.php');exit;}
 $_SESSION['role']=$u['role'];$_SESSION['name']=$u['name'];
}
