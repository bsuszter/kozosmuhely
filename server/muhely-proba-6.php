<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Vary: Origin');
function reply(int $status,array $body): never { http_response_code($status); echo json_encode($body); exit; }
if(($_SERVER['HTTP_ORIGIN']??'')!=='https://bsuszter.github.io') reply(403,['ok'=>false]);
header('Access-Control-Allow-Origin: https://bsuszter.github.io');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if(($_SERVER['REQUEST_METHOD']??'')==='OPTIONS') {http_response_code(204);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') reply(405,['ok'=>false]);
$stage='auth'; $file=null; $db=null;
try {
 $cfg=require dirname(__DIR__,2).'/muhely-db-config.php';
 $raw=file_get_contents('php://input',false,null,0,1025);
 if($raw===false||strlen($raw)>1024) reply(400,['ok'=>false]);
 $data=json_decode($raw,true);
 $key=$cfg['test_key']??null; $given=$data['key']??null;
 if(!is_string($key)||strlen($key)<20||!is_string($given)||!hash_equals($key,$given)) reply(401,['ok'=>false]);
 $start=hrtime(true);
 $stage='database';
 $db=new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['database'].';charset=utf8mb4',$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3,PDO::ATTR_EMULATE_PREPARES=>false]);
 $db->exec('CREATE TABLE IF NOT EXISTS muhely_load_probe (id CHAR(32) PRIMARY KEY, payload VARCHAR(64) NOT NULL) ENGINE=InnoDB');
 $id=bin2hex(random_bytes(16));
 $db->beginTransaction();
 $q=$db->prepare('INSERT INTO muhely_load_probe (id,payload) VALUES (?,?)');$q->execute([$id,'synthetic']);
 $q=$db->prepare('SELECT payload FROM muhely_load_probe WHERE id=?');$q->execute([$id]);
 if($q->fetchColumn()!=='synthetic') throw new RuntimeException();
 $db->rollBack();
 $stage='file';
 $bytes=random_bytes(65536);
 $file=tempnam(dirname(__DIR__,2),'muhelyload_');
 if($file===false) throw new RuntimeException();
 if(file_put_contents($file,$bytes)!==strlen($bytes)||file_get_contents($file)!==$bytes) throw new RuntimeException();
 if(!unlink($file)) throw new RuntimeException();$file=null;
 reply(200,['ok'=>true,'server_ms'=>round((hrtime(true)-$start)/1000000,2)]);
} catch(Throwable $e) {
 if($db instanceof PDO && $db->inTransaction()) $db->rollBack();
 if(is_string($file)&&is_file($file)) @unlink($file);
 reply(503,['ok'=>false,'stage'=>$stage]);
}
