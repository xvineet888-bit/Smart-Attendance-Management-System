<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/db.php';
$email=$argv[1]??'';$name=$argv[2]??'Administrator';
if(!filter_var($email,FILTER_VALIDATE_EMAIL)){exit("Usage: php setup_admin.php email [name]\n");}
$pass=getenv('ADMIN_PASSWORD');if(!$pass || strlen($pass)<12)exit("Set ADMIN_PASSWORD to at least 12 characters.\n");
if($conn->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->num_rows)exit("Admin already exists.\n");
$hash=password_hash($pass,PASSWORD_DEFAULT);$q=$conn->prepare("INSERT INTO users(name,email,password,role) VALUES (?,?,?,'admin')");$q->bind_param('sss',$name,$email,$hash);$q->execute();echo "Admin created.\n";
