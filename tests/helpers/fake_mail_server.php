<?php
// TEST ONLY: a tiny mail server on this PC. Saves what it receives. argv: port, mode (ssl|tls|plain), pem, out file
[, $port, $mode, $pem, $out] = $argv;
$ctx = stream_context_create(['ssl' => ['local_cert' => $pem, 'verify_peer' => false]]);
$srv = stream_socket_server(($mode === 'ssl' ? 'ssl' : 'tcp') . "://127.0.0.1:$port", $e, $m, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $ctx);
$end = time() + 60;
while (time() < $end) {
    $c = @stream_socket_accept($srv, 2); if (!$c) { continue; }
    $say = fn($t) => fwrite($c, "$t\r\n"); $log = ''; $data = false; $tls = $mode === 'ssl'; $auth = 0; $say('220 test');
    while (($l = fgets($c)) !== false) {
        $log .= $l; $t = rtrim($l);
        if ($data) { if ($t === '.') { $data = false; $say('250 queued'); } continue; }
        if ($auth > 0) { $auth--; $say($auth ? '334 UGFzc3dvcmQ6' : (str_contains($log, base64_encode('wrong')) ? '535 no' : '235 ok')); continue; }
        $v = strtoupper(substr($t, 0, 4));
        if ($v === 'EHLO') { $say('250-test'); if ($mode === 'tls' && !$tls) { $say('250-STARTTLS'); } $say('250 AUTH LOGIN'); }
        elseif ($v === 'STAR') { $say('220 go'); $tls = stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLS_SERVER); if (!$tls) { break; } }
        elseif ($v === 'AUTH') { if ($tls) { $auth = 2; $say('334 VXNlcm5hbWU6'); } else { $log .= "PASSWORD ASKED IN THE OPEN\n"; $say('500 no'); } }
        elseif ($v === 'DATA') { $data = true; $say('354 go'); }
        elseif ($v === 'QUIT') { $say('221 bye'); break; }
        else { $say('250 ok'); }
    }
    fclose($c); file_put_contents($out, ($tls ? 'ENCRYPTED' : 'OPEN') . "\n$log=====\n", FILE_APPEND);
}
