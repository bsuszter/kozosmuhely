<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Vary: Origin');
function out(int $s,array $a): never {http_response_code($s);echo json_encode($a,JSON_UNESCAPED_UNICODE);exit;}
$origin=$_SERVER['HTTP_ORIGIN']??'';
if(!in_array($origin,['https://bsuszter.github.io','https://interaktivfeladat.hu'],true))out(403,['error'=>'Tiltott eredet.']);
header('Access-Control-Allow-Origin: '.$origin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){http_response_code(204);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')out(405,['error'=>'POST szükséges.']);
function idok($s): bool{return is_string($s)&&preg_match('/^[a-f0-9]{32}$/D',$s)===1;}
function title($s): string{if(!is_string($s)||trim($s)===''||strlen($s)>120||!preg_match('//u',$s))out(400,['error'=>'Érvénytelen cím.']);return trim($s);}
function token(): string{return bin2hex(random_bytes(32));}
// Derive a stable invite from a private server key and a per-room random nonce.
function inviteToken(string $room,string $nonce,string $secret): string{return hash_hmac('sha256','km2-invite-v1:'.$room.':'.$nonce,$secret);}
function directory(string $p): void{if(!is_dir($p)&&!@mkdir($p,0700)&&!is_dir($p))throw new RuntimeException();if(is_link($p))throw new RuntimeException();}
// The new grouped deployment and the original API share private data outside public_html.
$home=(basename(__DIR__)==='kozosmuhely'&&basename(dirname(__DIR__))==='animacios-rendszer')?dirname(__DIR__,3):dirname(__DIR__,2);
$db=null;$newfile=null;
try{
 $cfg=require $home.'/muhely-db-config.php';
 $raw=file_get_contents('php://input',false,null,0,1400001);
 if($raw===false||strlen($raw)>1400000)out(413,['error'=>'Túl nagy kérés.']);
 $a=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 $key=$a['key']??null;$secret=$cfg['test_key']??null;
 if(!is_string($key)||strlen($key)>256||!is_string($secret)||strlen($secret)<20)out(401,['error'=>'Hozzáférés megtagadva.']);
 $teacher=hash_equals($secret,$key);
 $action=$a['action']??'';
 // Teacher-only, fixed 4×4 two-frame animation: no upload, no DB or filesystem writes.
 if($teacher&&$action==='gif_capability'){
  if(!class_exists('Imagick'))out(200,['gif'=>false,'reason'=>'missing']);
  $source=null;$frames=null;$check=null;
  try{
   if(!in_array('GIF',Imagick::queryFormats('GIF'),true))throw new RuntimeException();
   $source=new Imagick();
   $source->readImageBlob(base64_decode('R0lGODlhBAAEAIEAAAAAAP9aeAAAAAAAACH/C05FVFNDQVBFMi4wAwEAAAAh+QQJCgAAACwAAAAABAAEAAAICwABCAQQYKBBgwEBACH5BAkUAAAALAEAAQABAAEAgQAAAP9aeAAAAAAAAAgEAAMEBAA7',true));
   if($source->getNumberImages()!==2)throw new RuntimeException();
   $frames=$source->coalesceImages();
   foreach($frames as $frame){$frame->stripImage();$frame->setImageFormat('GIF');}
   $frames->setFirstIterator();
   $encoded=$frames->getImagesBlob();
   if(strlen($encoded)>65536)throw new RuntimeException();
   $check=new Imagick();$check->readImageBlob($encoded);
   if($check->getNumberImages()!==2)throw new RuntimeException();
   $check->setFirstIterator();$delay1=$check->getImageDelay();
   $check->nextImage();$delay2=$check->getImageDelay();
   if($delay1!==10||$delay2!==20)throw new RuntimeException();
   $result=['gif'=>true,'reason'=>'ok'];
  }catch(Throwable $e){$result=['gif'=>false,'reason'=>'failed'];}
  finally{foreach([$check,$frames,$source] as $im){if($im instanceof Imagick){$im->clear();$im->destroy();}}}
  out(200,$result);
 }
 if(!$teacher&&(!preg_match('/^[a-f0-9]{64}$/D',$key)||!in_array($action,['list','upload','download'],true)))out(403,['error'=>'Hozzáférés megtagadva.']);
 $db=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3,PDO::ATTR_EMULATE_PREPARES=>false]);
 // The teacher initializes the schema; student requests never create tables.
 if($teacher){
 $db->exec('CREATE TABLE IF NOT EXISTS km2_rooms (id CHAR(32) PRIMARY KEY, title VARCHAR(120) NOT NULL, invite_hash CHAR(64) NOT NULL UNIQUE, active TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
 $db->exec('CREATE TABLE IF NOT EXISTS km2_items (id CHAR(32) PRIMARY KEY, room CHAR(32) NOT NULL, title VARCHAR(120) NOT NULL, mime VARCHAR(32) NOT NULL, bytes INT UNSIGNED NOT NULL, created TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(room)) ENGINE=InnoDB');
 $db->exec('CREATE TABLE IF NOT EXISTS km2_guard (id INT PRIMARY KEY) ENGINE=InnoDB');
 $db->exec('CREATE TABLE IF NOT EXISTS km2_invites (room CHAR(32) PRIMARY KEY, nonce CHAR(64) NOT NULL) ENGINE=InnoDB');
 $db->exec('INSERT IGNORE INTO km2_guard VALUES (1)');
 }
 if($teacher&&$action==='rooms')out(200,['rooms'=>$db->query('SELECT id,title,active FROM km2_rooms ORDER BY title')->fetchAll(PDO::FETCH_ASSOC)]);
 if($teacher&&$action==='create'){
 $name=title($a['title']??null);$id=bin2hex(random_bytes(16));$nonce=token();$t=inviteToken($id,$nonce,$secret);
 $db->beginTransaction();$db->query('SELECT id FROM km2_guard WHERE id=1 FOR UPDATE')->fetchColumn();
 if((int)$db->query('SELECT COUNT(*) FROM km2_rooms')->fetchColumn()>=20){$db->rollBack();out(409,['error'=>'Legfeljebb 20 műhely.']);}
 $q=$db->prepare('INSERT INTO km2_rooms VALUES (?,?,?,1)');$q->execute([$id,$name,hash('sha256',$t)]);$q=$db->prepare('INSERT INTO km2_invites (room,nonce) VALUES (?,?)');$q->execute([$id,$nonce]);$db->commit();out(201,['id'=>$id,'invite'=>$t]);
 }
 $room=$a['room']??'';
 if(!idok($room))out(400,['error'=>'Érvénytelen műhely.']);
 $q=$db->prepare('SELECT * FROM km2_rooms WHERE id=?');$q->execute([$room]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r||(!$teacher&&(!(int)$r['active']||!hash_equals($r['invite_hash'],hash('sha256',$key)))))out(403,['error'=>'A műhely nem elérhető.']);
 if($teacher&&$action==='invite'){
 $q=$db->prepare('SELECT r.invite_hash,i.nonce FROM km2_rooms r LEFT JOIN km2_invites i ON i.room=r.id WHERE r.id=?');$q->execute([$room]);$current=$q->fetch(PDO::FETCH_ASSOC);
 $t=is_string($current['nonce']??null)?inviteToken($room,$current['nonce'],$secret):null;
 if($t!==null&&!hash_equals($current['invite_hash'],hash('sha256',$t)))$t=null;
 out(200,['invite'=>$t]);
 }
 if($teacher&&$action==='rotate'){
 $nonce=token();$t=inviteToken($room,$nonce,$secret);
 $db->beginTransaction();
 $q=$db->prepare('UPDATE km2_rooms SET invite_hash=? WHERE id=?');$q->execute([hash('sha256',$t),$room]);
 $q=$db->prepare('INSERT INTO km2_invites (room,nonce) VALUES (?,?) ON DUPLICATE KEY UPDATE nonce=?');$q->execute([$room,$nonce,$nonce]);
 $db->commit();out(200,['invite'=>$t]);
 }
 if($teacher&&$action==='reopen'){
 $q=$db->prepare('UPDATE km2_rooms SET active=1 WHERE id=?');$q->execute([$room]);out(200,['ok'=>true]);
 }
 if($teacher&&$action==='close'){
 $q=$db->prepare('UPDATE km2_rooms SET active=0 WHERE id=?');$q->execute([$room]);out(200,['ok'=>true]);
 }
 if($action==='list'){
 $q=$db->prepare('SELECT id,title,mime,bytes FROM km2_items WHERE room=? ORDER BY created DESC,id DESC');$q->execute([$room]);out(200,['title'=>$r['title'],'items'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
 }
 $root=$home.'/kozosmuhely-adatok';
 if($action==='upload'){
 $name=title($a['title']??null);$b=$a['image']??null;
 if(!is_string($b)||($img=base64_decode($b,true))===false||strlen($img)>1048576||strlen($img)<16)out(400,['error'=>'Legfeljebb 1 MiB-os kép.']);
 $info=@getimagesizefromstring($img);
 if(!$info||!in_array($info['mime'],['image/png','image/jpeg'],true)||$info[0]<1||$info[1]<1||$info[0]>2048||$info[1]>2048)out(400,['error'=>'Csak PNG/JPEG, legfeljebb 2048 × 2048.']);
 // Require server-side decoding and re-encoding; do not retain arbitrary uploaded bytes.
 if(!function_exists('imagecreatefromstring'))out(503,['error'=>'A szerveren nincs GD képfeldolgozás.']);
 $im=@imagecreatefromstring($img);if(!$im)out(400,['error'=>'Nem olvasható kép.']);
 ob_start();if($info['mime']==='image/png'){imagealphablending($im,false);imagesavealpha($im,true);$ok=imagepng($im);}else{$ok=imagejpeg($im,null,90);} $img=ob_get_clean();imagedestroy($im);
 if(!$ok||!is_string($img)||strlen($img)>1048576)out(400,['error'=>'A feldolgozott kép túl nagy.']);
 $db->beginTransaction();$db->query('SELECT id FROM km2_guard WHERE id=1 FOR UPDATE')->fetchColumn();
 $q=$db->prepare('SELECT active,invite_hash FROM km2_rooms WHERE id=? FOR UPDATE');$q->execute([$room]);$fresh=$q->fetch(PDO::FETCH_ASSOC);
 if(!$teacher&&(!(int)$fresh['active']||!hash_equals($fresh['invite_hash'],hash('sha256',$key)))){$db->rollBack();out(403,['error'=>'A műhely lezárult.']);}
 $q=$db->prepare('SELECT COUNT(*) n,COALESCE(SUM(bytes),0) b FROM km2_items WHERE room=?');$q->execute([$room]);$stats=$q->fetch(PDO::FETCH_ASSOC);
 $total=(int)$db->query('SELECT COALESCE(SUM(bytes),0) FROM km2_items')->fetchColumn();
 if((int)$stats['n']>=50||(int)$stats['b']+strlen($img)>10485760||$total+strlen($img)>52428800){$db->rollBack();out(409,['error'=>'A tárhelykeret megtelt.']);}
 directory($root);directory($root.'/'.$room);
 $id=bin2hex(random_bytes(16));$path=$root.'/'.$room.'/'.$id.($info['mime']==='image/png'?'.png':'.jpg');
 $f=fopen($path,'xb');if(!$f)throw new RuntimeException();$newfile=$path;@chmod($path,0600);$written=fwrite($f,$img);fclose($f);if($written!==strlen($img))throw new RuntimeException();
 $q=$db->prepare('INSERT INTO km2_items (id,room,title,mime,bytes) VALUES (?,?,?,?,?)');$q->execute([$id,$room,$name,$info['mime'],strlen($img)]);$db->commit();$newfile=null;out(201,['id'=>$id]);
 }
 if(!in_array($action,['download','delete'],true))out(400,['error'=>'Ismeretlen művelet.']);
 $id=$a['id']??'';if(!idok($id))out(400,['error'=>'Érvénytelen azonosító.']);
 $q=$db->prepare('SELECT mime FROM km2_items WHERE room=? AND id=?');$q->execute([$room,$id]);$mime=$q->fetchColumn();
 if(!$mime)out(404,['error'=>'Nincs ilyen alkotás.']);
 $path=$root.'/'.$room.'/'.$id.($mime==='image/png'?'.png':'.jpg');
 if($action==='download'){
 $img=@file_get_contents($path,false,null,0,1048577);if($img===false||strlen($img)>1048576)out(404,['error'=>'A fájl nem elérhető.']);out(200,['mime'=>$mime,'image'=>base64_encode($img)]);
 }
 if(!$teacher)out(403,['error'=>'Csak a tanár törölhet.']);
 $db->beginTransaction();$db->query('SELECT id FROM km2_guard WHERE id=1 FOR UPDATE')->fetchColumn();
 if(is_file($path)&&!unlink($path))throw new RuntimeException();
 $q=$db->prepare('DELETE FROM km2_items WHERE room=? AND id=?');$q->execute([$room,$id]);$db->commit();out(200,['ok'=>true]);
}catch(Throwable $e){if($db instanceof PDO&&$db->inTransaction())$db->rollBack();if($newfile!==null)@unlink($newfile);out(503,['error'=>'Szerveroldali hiba.']);}
