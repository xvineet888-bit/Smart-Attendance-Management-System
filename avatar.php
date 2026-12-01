<?php
require __DIR__.'/bootstrap.php';
require __DIR__.'/db.php';
if(empty($_SESSION['user_id'])){http_response_code(403);exit;}
$name=$_GET['file']??'';
if(!is_string($name)||$name===''||strlen($name)>255||preg_match('~[\\\\/\x00-\x1f]~',$name)||$name==='.'||$name==='..'){http_response_code(404);exit;}
if($name==='default.png'){header('Location: assets/default.svg');exit;}
$q=$conn->prepare('SELECT id,role FROM users WHERE avatar=?');$q->bind_param('s',$name);$q->execute();$rows=$q->get_result();$allowed=false;
while($u=$rows->fetch_assoc()){if((int)$u['id']===(int)$_SESSION['user_id']||$_SESSION['role']==='admin'||($_SESSION['role']==='teacher'&&$u['role']==='student')){$allowed=true;break;}}
if(!$allowed){http_response_code(404);exit;}
$base=realpath(storage_dir());$path=$base?realpath($base.DIRECTORY_SEPARATOR.$name):false;
if(!$path||dirname($path)!==$base||!is_file($path)){http_response_code(404);exit;}
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
if(!in_array($mime,['image/jpeg','image/png','image/gif','image/webp'],true)||!getimagesize($path)){http_response_code(404);exit;}
header('Content-Type: '.$mime);header('Content-Disposition: inline');readfile($path);
