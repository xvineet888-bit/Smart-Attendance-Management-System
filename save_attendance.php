<?php
require __DIR__.'/bootstrap.php';require __DIR__.'/db.php';
if($_SERVER['REQUEST_METHOD']!=='POST'||($_SESSION['role']??'')!=='teacher'){http_response_code(403);exit;}
$date=$_POST['attendance_date']??'';$subject=$_POST['subject']??'';$statuses=$_POST['status']??[];
if(!valid_date($date)||$date>date('Y-m-d')||!is_array($statuses)){http_response_code(400);exit('Invalid attendance');}
$q=$conn->prepare('SELECT id FROM subjects WHERE name=?');$q->bind_param('s',$subject);$q->execute();if(!$q->get_result()->num_rows)exit('Unknown subject');
$q=$conn->prepare("INSERT INTO attendance(student_id,date,subject,status) SELECT id,?,?,? FROM users WHERE id=? AND role='student' ON DUPLICATE KEY UPDATE status=VALUES(status)");
$conn->begin_transaction();foreach($statuses as $id=>$status){if(!in_array($status,['Present','Absent','Leave'],true)){$conn->rollback();exit('Invalid status');}$q->bind_param('sssi',$date,$subject,$status,$id);$q->execute();}$conn->commit();header('Location: teacher_dashboard.php');exit;
