<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Vary: Origin');
$origin='https://bsuszter.github.io';
function answer(int $status, bool $ok): void {
 http_response_code($status); echo json_encode(['ok'=>$ok]); exit;
}
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin) answer(403,false);
header('Access-Control-Allow-Origin: '.$origin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if ($method==='OPTIONS') {http_response_code(204);exit;}
if ($method!=='POST') answer(405,false);
try {
 $cfg=require dirname(__DIR__,2).'/muhely-db-config.php';
 $key=$cfg['test_key'] ?? '';
 if (!is_string($key)||strlen($key)<20) answer(503,false);
 $raw=file_get_contents('php://input',false,null,0,1025);
 if ($raw===false||strlen($raw)>1024) answer(400,false);
 $data=json_decode($raw,true);
 $provided=is_array($data)?($data['key']??null):null;
 if (!is_string($provided)||!hash_equals($key,$provided)) answer(401,false);
 answer(200,true);
} catch (Throwable $e) {answer(503,false);}
