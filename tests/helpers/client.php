<?php
// The client of the page tests. Never prints the password.
require __DIR__ . '/support.php';
require $argv[1] . '/connection/database.php';
$pw = load_config()['seed_password'];
$base = 'http://127.0.0.1:8091/testsite/libsys/';
function http(string $path, ?array $post = null, string &$jar = '', array $headers = []): array
{
    global $base;
    $c = curl_init($base . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30, CURLOPT_COOKIE => $jar, CURLOPT_HTTPHEADER => $headers]);
    if ($post !== null) { curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $r = curl_exec($c); $n = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    $h = substr($r, 0, $n);
    if (preg_match_all('/^Set-Cookie: (libsys_session=[^;]*)(.*)$/mi', $h, $m)) { $jar = end($m[1]); }
    return ['code' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'head' => $h, 'body' => substr($r, $n), 'to' => preg_match('/^Location: (.*)$/mi', $h, $l) ? trim($l[1]) : ''];
}
function token(string $b): string { return preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $b, $m) ? $m[1] : ''; }
function login(string $mail, array $headers = []): array
{
    global $pw; $jar = '';
    $p = http('auth/login.php', null, $jar, $headers);
    $r = http('auth/login.php', ['email' => $mail, 'password' => $pw, 'csrf_token' => token($p['body'])], $jar, $headers);
    return [$r, $jar];
}
