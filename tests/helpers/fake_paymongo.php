<?php
// TEST ONLY: a pretend PayMongo on this PC. State in a file. /_set changes a session, /_log shows requests, /_mode sets a global failure.
$f = __DIR__ . '/fakepay.json';
$s = is_file($f) ? json_decode(file_get_contents($f), true) : ['n' => 0, 'all' => [], 'log' => [], 'mode' => ''];
$save = function () use ($f, &$s) { file_put_contents($f, json_encode($s)); };
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if ($path === '/_set') { $s['all'][$_GET['id']] = array_merge($s['all'][$_GET['id']] ?? [], json_decode($_GET['v'], true)); $save(); exit('{}'); }
if ($path === '/_mode') { $s['mode'] = $_GET['m']; $save(); exit('{}'); }
if ($path === '/_log') { echo json_encode($s['log']); $s['log'] = []; $save(); exit; }
if (str_starts_with($path, '/pay/')) { header('Content-Type: text/html'); exit('<h1>Pretend PayMongo page</h1>'); }
$body = json_decode(file_get_contents('php://input'), true);
$s['log'][] = ['m' => $_SERVER['REQUEST_METHOD'], 'p' => $path, 'auth' => $_SERVER['PHP_AUTH_USER'] ?? '', 'pw' => $_SERVER['PHP_AUTH_PW'] ?? '', 'key' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '', 'body' => $body]; $save();
if ($s['mode'] === 'down') { http_response_code(500); exit('<html>'); }
if ($s['mode'] === 'refuse') { http_response_code(400); exit('{"errors":[{"code":"parameter_invalid"}]}'); }
$show = function ($id) use (&$s) { $x = $s['all'][$id]; return json_encode(['data' => ['id' => $x['id'] ?? $id, 'type' => 'checkout_session', 'attributes' => ['checkout_url' => $x['url'] ?? "http://127.0.0.1:8099/pay/$id", 'livemode' => $x['live'] ?? false, 'status' => $x['status'] ?? 'active', 'payments' => array_map(fn($p) => ['id' => 'pay_1', 'type' => 'payment', 'attributes' => $p], $x['payments'] ?? [])]]]); };
if ($path === '/v1/checkout_sessions') { $id = 'cs_fake' . ++$s['n']; $s['all'][$id] = ['amount' => $body['data']['attributes']['line_items'][0]['amount']] + ($s['mode'] === 'live' ? ['live' => true] : []) + ($s['mode'] === 'evil' ? ['url' => 'https://evil.example.net/'] : []); $save(); exit($show($id)); }
if (preg_match('#^/v1/checkout_sessions/(\w+)(/expire)?$#', $path, $m)) {
    if (!isset($s['all'][$m[1]])) { http_response_code(404); exit('{"errors":[]}'); }
    if (isset($m[2])) { $x = $s['all'][$m[1]]; if (($x['status'] ?? '') === 'expired' || !empty($x['payments']) || !empty($x['busy'])) { http_response_code(400); exit('{"errors":[]}'); } $s['all'][$m[1]]['status'] = 'expired'; $save(); }
    exit($show($m[1]));
}
http_response_code(404); echo '{}';
