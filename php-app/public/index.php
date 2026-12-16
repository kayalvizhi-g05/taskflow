<?php
ini_set('session.save_handler','redis');
ini_set('session.save_path','tcp://'.getenv('REDIS_HOST').':6379');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$db=new PDO('mysql:host='.getenv('MYSQL_HOST').';dbname='.getenv('MYSQL_DATABASE').';charset=utf8mb4',getenv('MYSQL_USER'),getenv('MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function api($path,$data=null){$opts=['http'=>['method'=>$data===null?'GET':'POST','header'=>"X-API-Token: ".getenv('API_TOKEN')."\r\nContent-Type: application/json\r\n",'timeout'=>3]];if($data!==null)$opts['http']['content']=json_encode($data);$r=@file_get_contents(getenv('API_URL').$path,false,stream_context_create($opts));return $r===false?null:json_decode($r,true);}
function go(){header('Location: /');exit;}
$error='';$uid=$_SESSION['uid']??null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){http_response_code(403);exit('Invalid CSRF token');}
 $action=$_POST['action']??'';
 try{
 if($action==='register'||$action==='login'){
 $email=trim($_POST['email']??'');$pw=$_POST['password']??'';
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pw)<8)throw new RuntimeException('Enter a valid email and password of at least 8 characters.');
 if($action==='register'){$s=$db->prepare('INSERT INTO users(email,password) VALUES(?,?)');$s->execute([$email,password_hash($pw,PASSWORD_DEFAULT)]);}
 $s=$db->prepare('SELECT * FROM users WHERE email=?');$s->execute([$email]);$u=$s->fetch(PDO::FETCH_ASSOC);
 if(!$u||!password_verify($pw,$u['password']))throw new RuntimeException('Invalid credentials');
 session_regenerate_id(true);$_SESSION['uid']=$u['id'];go();
 }
 if(!$uid)throw new RuntimeException('Please sign in');
 if($action==='logout'){session_destroy();go();}
 $id=(int)($_POST['id']??0);
 if($action==='create'||$action==='update'){
 $title=trim($_POST['title']??'');$priority=$_POST['priority']??'Medium';$due=$_POST['due']?:null;
 if(!$title||strlen($title)>255||!in_array($priority,['Low','Medium','High'],true))throw new RuntimeException('Invalid task');
 if($action==='create'){$s=$db->prepare('INSERT INTO tasks(user_id,title,priority,due) VALUES(?,?,?,?)');$s->execute([$uid,$title,$priority,$due]);$id=(int)$db->lastInsertId();}
 else {$s=$db->prepare('UPDATE tasks SET title=?,priority=?,due=? WHERE id=? AND user_id=?');$s->execute([$title,$priority,$due,$id,$uid]);}
 }elseif($action==='toggle'||$action==='delete'){$s=$db->prepare($action==='toggle'?'UPDATE tasks SET done=NOT done WHERE id=? AND user_id=?':'DELETE FROM tasks WHERE id=? AND user_id=?');$s->execute([$id,$uid]);}else throw new RuntimeException('Unknown action');
 if($s->rowCount()>0 && !api('/events',['user_id'=>$uid,'action'=>$action,'task_id'=>$id]))$_SESSION['notice']='Task saved, but activity service unavailable.';
 go();
 }catch(PDOException $ex){$error='Database operation failed. Email may already exist.';}catch(RuntimeException $ex){$error=$ex->getMessage();}
}
$tasks=[];$stats=null;if($uid){$s=$db->prepare('SELECT * FROM tasks WHERE user_id=? ORDER BY id DESC');$s->execute([$uid]);$tasks=$s->fetchAll(PDO::FETCH_ASSOC);$stats=api('/stats/'.$uid);}
function hidden($action,$id=0){echo '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.e($action).'"><input type="hidden" name="id" value="'.e($id).'">';}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TaskFlow</title><style>body{font:16px system-ui;background:#eef2f7;color:#17243a;margin:0}main{max-width:960px;margin:40px auto;padding:20px}section,article{background:white;padding:22px;border-radius:12px;margin:15px 0;box-shadow:0 2px 8px #0001}input,select,button{font:inherit;padding:10px;border:1px solid #ccd4df;border-radius:6px;margin:4px}button{background:#2457a7;color:white;cursor:pointer}small{color:#53647b}.error{color:#a22}.done{border-left:5px solid #21966a}header{display:flex;justify-content:space-between;align-items:center}</style><main><header><h1>TaskFlow</h1><?php if($uid):?><form method="post"><?php hidden('logout');?><button>Sign out</button></form><?php endif;?></header><p>PHP · Python · MySQL · MongoDB · Redis</p><p class="error"><?=e($error)?> <?=e($_SESSION['notice']??'')?></p><?php unset($_SESSION['notice']);?>
<?php if(!$uid):?><section><h2>Sign in or create an account</h2><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input name="email" type="email" placeholder="Email" required><input name="password" type="password" minlength="8" placeholder="Password" required><button name="action" value="login">Sign in</button><button name="action" value="register">Register</button></form></section><?php else:?>
<section><h2>Dashboard</h2><p>Total: <?=count($tasks)?> · Completed: <?=count(array_filter($tasks,fn($t)=>$t['done']))?></p><small>Python analytics: <?= $stats===null?'Unavailable':e($stats['completed'].' / '.$stats['total'].' completed (cached up to 30 seconds)')?></small></section>
<section><h2>New task</h2><form method="post"><?php hidden('create');?><input name="title" required maxlength="255" placeholder="Task title"><select name="priority"><option>Low</option><option selected>Medium</option><option>High</option></select><input type="date" name="due"><button>Add task</button></form></section>
<?php foreach($tasks as $t):?><article class="<?=$t['done']?'done':''?>"><small><?=$t['done']?'Completed':'Pending'?></small><form method="post"><?php hidden('update',$t['id']);?><input name="title" required maxlength="255" value="<?=e($t['title'])?>"><select name="priority"><?php foreach(['Low','Medium','High'] as $p):?><option <?=$p===$t['priority']?'selected':''?>><?=e($p)?></option><?php endforeach;?></select><input type="date" name="due" value="<?=e($t['due'])?>"><button>Save</button></form><form method="post"><?php hidden('toggle',$t['id']);?><button>Toggle status</button></form><form method="post"><?php hidden('delete',$t['id']);?><button>Delete</button></form></article><?php endforeach;?>
<section><h2>Recent activity (MongoDB)</h2><?php foreach($stats['recent_activity']??[] as $event):?><p><?=e($event['action'])?> · Task #<?=e($event['task_id'])?> · <?=e($event['at'])?></p><?php endforeach;?></section><?php endif;?></main></html>
