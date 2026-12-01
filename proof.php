<?php
require __DIR__.'/bootstrap.php';require __DIR__.'/db.php';
if(empty($_SESSION['user_id'])){http_response_code(403);exit;}
$id=(int)($_GET['id']??0);$q=$conn->prepare('SELECT student_id,document_path FROM leave_requests WHERE id=?');$q->bind_param('i',$id);$q->execute();$r=$q->get_result()->fetch_assoc();
if(!$r || ($_SESSION['role']!=='teacher' && (int)$r['student_id']!==(int)$_SESSION['user_id'])){http_response_code(404);exit;}
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
send_stored($r['document_path']??'', 'proof');
