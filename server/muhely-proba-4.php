<?php
declare(strict_types=1);
$origin = 'https://bsuszter.github.io';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Vary: Origin');
if (($_SERVER['HTTP_ORIGIN'] ?? '') === $origin) {
 header('Access-Control-Allow-Origin: '.$origin);
 header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
 header('Access-Control-Allow-Headers: Content-Type');
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') { http_response_code(204); exit; }
if ($method === 'GET') { echo json_encode(['ok'=>true,'test'=>'GET']); exit; }
if ($method !== 'POST') { http_response_code(405); exit; }
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin) { http_response_code(403); exit; }
$raw = file_get_contents('php://input', false, null, 0, 257);
if ($raw === false || strlen($raw)>256 || json_decode($raw,true)!==['probe'=>'kozosmuhely']) { http_response_code(400); echo '{"ok":false}'; exit; }
echo '{"ok":true,"test":"POST"}';
