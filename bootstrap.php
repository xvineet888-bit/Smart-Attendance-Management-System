<?php
declare(strict_types=1);
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','samesite'=>'Lax']);
session_start();
date_default_timezone_set('Asia/Kolkata');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; }
if ($_SERVER['REQUEST_METHOD']==='POST' && (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf']))) { http_response_code(403); exit('Invalid request token. Reload the page.'); }
function confirm_mutation(array $keys): void {
 foreach ($keys as $key) if (isset($_GET[$key])) {
  if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo '<!doctype html><meta charset="utf-8"><title>Confirm action</title><h2>Confirm this action</h2><form method="post">'.csrf_field().'<button>Confirm</button> <a href="'.h(basename($_SERVER['SCRIPT_NAME'])).'">Cancel</a></form>'; exit; }
 }
}
function valid_date($v): bool { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v) && ($d=DateTimeImmutable::createFromFormat('!Y-m-d',$v)) && $d->format('Y-m-d')===$v; }
function rate_limit(string $scope,int $max,int $seconds): void {
 global $conn; $key=hash('sha256',$scope.'|'.($_SERVER['REMOTE_ADDR']??'cli').'|'.($scope==='otp'?($_SESSION['user_id']??0):''));
 $q=$conn->prepare('INSERT INTO rate_limits VALUES (?,1,DATE_ADD(NOW(), INTERVAL ? SECOND)) ON DUPLICATE KEY UPDATE hits=IF(expires_at<=NOW(),1,hits+1), expires_at=IF(expires_at<=NOW(),VALUES(expires_at),expires_at)'); $q->bind_param('si',$key,$seconds); $q->execute();
 $q=$conn->prepare('SELECT hits FROM rate_limits WHERE bucket=?'); $q->bind_param('s',$key); $q->execute(); if ($q->get_result()->fetch_assoc()['hits']>$max) {http_response_code(429);exit('Too many attempts. Try again later.');}
}
function storage_dir(): string { $dir=getenv('ATTENDANCE_STORAGE') ?: dirname(rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/\\')).'/attendance-private'; $root=realpath($_SERVER['DOCUMENT_ROOT']??''); $parent=realpath(dirname($dir)); if(!$parent || ($root && ($parent===$root || str_starts_with($parent,$root.DIRECTORY_SEPARATOR)))) throw new RuntimeException('Configure storage outside document root'); return $dir; }
function store_upload(array $f,bool $proof): string {
 if (($f['error']??-1)!==UPLOAD_ERR_OK || $f['size']>5*1024*1024 || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Upload failed');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $types=['image/jpeg'=>'jpg','image/png'=>'png']; if($proof)$types['application/pdf']='pdf';
 if(!isset($types[$mime]) || ($mime!=='application/pdf' && !getimagesize($f['tmp_name']))) throw new RuntimeException('Invalid file');
 $dir=storage_dir(); if(!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('Storage unavailable');
 $name=($proof?'proof-':'avatar-').bin2hex(random_bytes(24)).'.'.$types[$mime]; if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)) throw new RuntimeException('Upload failed'); return $name;
}
function send_stored(string $name,string $prefix): void {
 if ($prefix !== 'proof') {http_response_code(404);exit;}
 // Original database rows used uploads/leave_ID_TIMESTAMP.ext.
 if (str_starts_with($name,'uploads/')) $name=substr($name,8);
 if (!preg_match('/^(?:proof-[a-f0-9]{48}|leave_[0-9]+_[0-9]+)\.(jpg|jpeg|png|pdf)$/iD',$name)) {http_response_code(404);exit;}
 $base=realpath(storage_dir()); $path=$base?realpath($base.DIRECTORY_SEPARATOR.$name):false;
 if (!$path || dirname($path)!==$base || !is_file($path)) {http_response_code(404);exit;}
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
 if (!in_array($mime,['image/jpeg','image/png','application/pdf'],true) || ($mime!=='application/pdf' && !getimagesize($path))) {http_response_code(404);exit;}
 if (isset($_GET['preview']) && $mime !== 'application/pdf') {
  header('Content-Type: text/html; charset=UTF-8');
  $src='proof.php?id='.(int)($_GET['id']??0);
  echo '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>html,body{margin:0;height:100%;background:#eef1f5}body{display:grid;place-items:center}img{max-width:100%;max-height:100vh;object-fit:contain}</style></head><body><img alt="Leave proof" src="'.h($src).'"></body></html>';exit;
 }
 header('Content-Type: '.$mime); header('Content-Disposition: inline; filename="'.$name.'"'); header('Content-Length: '.filesize($path)); readfile($path);exit;
}
