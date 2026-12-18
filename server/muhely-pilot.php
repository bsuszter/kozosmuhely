<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
header('Vary: Origin');
function reply(int $status,array $body): never {http_response_code($status);echo json_encode($body,JSON_UNESCAPED_UNICODE);exit;}
if(($_SERVER['HTTP_ORIGIN']??'')!=='https://bsuszter.github.io') reply(403,['error'=>'Tiltott eredet.']);
header('Access-Control-Allow-Origin: https://bsuszter.github.io');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
$method=$_SERVER['REQUEST_METHOD']??'';
if($method==='OPTIONS'){http_response_code(204);exit;}
if($method!=='POST')reply(405,['error'=>'POST szükséges.']);
try{
 $cfg=require dirname(__DIR__,2).'/muhely-db-config.php';
 $raw=file_get_contents('php://input',false,null,0,1400001);
 if($raw===false||strlen($raw)>1400000)reply(413,['error'=>'Túl nagy kérés.']);
 $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 if(!is_array($data))reply(400,['error'=>'Hibás kérés.']);
 $key=$data['key']??null;$secret=$cfg['test_key']??null;
 if(!is_string($key)||!is_string($secret)||strlen($secret)<20||!hash_equals($secret,$key))reply(401,['error'=>'Hibás hozzáférési kód.']);
 $action=$data['action']??'';
 if(!in_array($action,['list','upload','download','delete'],true))reply(400,['error'=>'Ismeretlen művelet.']);
 $db=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3,PDO::ATTR_EMULATE_PREPARES=>false]);
 $db->exec('CREATE TABLE IF NOT EXISTS km_pilot_images (id CHAR(32) PRIMARY KEY, title VARCHAR(80) NOT NULL, mime VARCHAR(32) NOT NULL, bytes INT UNSIGNED NOT NULL, image MEDIUMBLOB NOT NULL, created TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
 $db->exec('CREATE TABLE IF NOT EXISTS km_pilot_guard (id INT PRIMARY KEY) ENGINE=InnoDB');
 $db->exec('INSERT IGNORE INTO km_pilot_guard (id) VALUES (1)');
 if($action==='list'){
  $rows=$db->query('SELECT id,title,mime,bytes,created FROM km_pilot_images ORDER BY created DESC,id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
  reply(200,['items'=>$rows]);
 }
 if($action==='upload'){
  $title=$data['title']??'';$encoded=$data['image']??'';
  if(!is_string($title)||strlen($title)>80||trim($title)===''||!preg_match('//u',$title)||!is_string($encoded))reply(400,['error'=>'Érvénytelen cím vagy kép.']);
  $image=base64_decode($encoded,true);
  if($image===false||strlen($image)>1048576||strlen($image)<16)reply(400,['error'=>'Legfeljebb 1 MiB-os kép tölthető fel.']);
  $info=@getimagesizefromstring($image);
  if(!$info||!in_array($info['mime'],['image/png','image/jpeg'],true)||$info[0]<1||$info[1]<1||$info[0]>2048||$info[1]>2048)reply(400,['error'=>'Csak PNG vagy JPEG, legfeljebb 2048 × 2048 képpont.']);
  $db->beginTransaction();
  $db->query('SELECT id FROM km_pilot_guard WHERE id=1 FOR UPDATE')->fetchColumn();
  $stats=$db->query('SELECT COUNT(*) AS n,COALESCE(SUM(bytes),0) AS total FROM km_pilot_images')->fetch(PDO::FETCH_ASSOC);
  if((int)$stats['n']>=50||(int)$stats['total']+strlen($image)>10485760){$db->rollBack();reply(409,['error'=>'A próbaelemtár megtelt.']);}
  $id=bin2hex(random_bytes(16));
  $q=$db->prepare('INSERT INTO km_pilot_images (id,title,mime,bytes,image) VALUES (?,?,?,?,?)');
  $q->execute([$id,trim($title),$info['mime'],strlen($image),$image]);
  $db->commit();reply(201,['id'=>$id]);
 }
 $id=$data['id']??'';
 if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))reply(400,['error'=>'Hibás azonosító.']);
 if($action==='delete'){
  $q=$db->prepare('DELETE FROM km_pilot_images WHERE id=?');$q->execute([$id]);reply(200,['ok'=>true]);
 }
 $q=$db->prepare('SELECT mime,image FROM km_pilot_images WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
 if(!$row)reply(404,['error'=>'A kép nem található.']);
 reply(200,['mime'=>$row['mime'],'image'=>base64_encode($row['image'])]);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();reply(503,['error'=>'A művelet nem sikerült. Ellenőrizd a szerver konfigurációját.']);}
