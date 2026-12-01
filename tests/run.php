<?php
/*
 * Runs the tests.   php tests/run.php [all|rules|pages|demo|part of a name] [--force] [--verbose]
 *
 * They use the real database, but every change is undone. While they run, they lock our tables for moments,
 * so they refuse to start if someone used the app in the last 5 minutes (--force skips that).
 * They expect the mock data. After real use, a few can fail because the data changed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Manila');
chdir(dirname(__DIR__));

$root = getcwd();
$options = array_slice($argv, 1);
$isForced = in_array('--force', $options, true);
$isVerbose = in_array('--verbose', $options, true);
$wanted = array_values(array_filter($options, fn($option) => !str_starts_with($option, '--')))[0] ?? 'all';

require "$root/connection/database.php";
require __DIR__ . '/helpers/dates.php';

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function stop(string $why): never
{
    fwrite(STDERR, $why . PHP_EOL);
    exit(1);
}

/** Minutes since someone last used the app: its audit log, and Apache's log if it is where XAMPP puts it. */
function minutes_idle(): float
{
    $last = strtotime((string) db()->query("SELECT COALESCE(MAX(created_at), '2000-01-01') FROM dbo.libsys_audit_logs WHERE user_agent IS NULL OR user_agent <> 'Mock data'")->fetchColumn());
    $log = 'C:/xampp/apache/logs/access.log';

    if (is_file($log)) {
        $tail = file_get_contents($log, false, null, max(0, filesize($log) - 200000));
        foreach (explode("\n", $tail) as $line) {
            // Pages of ours, whatever the folder is called in htdocs
            if (preg_match('#\[(\d{2}/\w{3}/\d{4}):(\d\d:\d\d:\d\d) ([+-]\d{4})\] "\w+ /[^ ]*(?:/pages/|/api/|/auth/)#', $line, $part)) {
                $last = max($last, strtotime(str_replace('/', ' ', $part[1]) . " {$part[2]} {$part[3]}"));
            }
        }
    }

    return (time() - $last) / 60;
}

/** Starts a program without a shell, so it can be stopped exactly. */
function start(array $command, array $env = [], ?string $output = null): mixed
{
    $null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
    $out = $output === null ? $null : ['file', $output, 'w'];

    return proc_open($command, [['pipe', 'r'], $out, $out], $pipes, null, $env + getenv(), ['bypass_shell' => true]);
}

function end_program(mixed &$program): void
{
    if (is_resource($program)) {
        proc_terminate($program);
        proc_close($program);
    }
    $program = null;
}

function copy_folder(string $from, string $to): void
{
    mkdir($to, 0700, true);
    foreach (array_diff(scandir($from), ['.', '..']) as $name) {
        is_dir("$from/$name") ? copy_folder("$from/$name", "$to/$name") : copy("$from/$name", "$to/$name");
    }
}

/** Only ever called on our own temporary folder. Links are removed, not followed. */
function remove_folder(string $folder): void
{
    foreach (is_dir($folder) ? array_diff(scandir($folder), ['.', '..']) : [] as $name) {
        is_dir("$folder/$name") && !is_link("$folder/$name") ? remove_folder("$folder/$name") : @unlink("$folder/$name");
    }
    @rmdir($folder);
}

/** Number of rows per table, to prove that nothing was left behind. */
function row_counts(): array
{
    $counts = [];
    foreach (db()->query("SELECT name FROM sys.tables WHERE name LIKE 'libsys[_]%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $counts[$table] = (int) db()->query("SELECT COUNT(*) FROM dbo.[$table]")->fetchColumn();
    }

    return $counts;
}

function is_port_free(int $port): bool
{
    $socket = @stream_socket_client("tcp://127.0.0.1:$port", $code, $text, 0.3);

    return $socket === false;
}

// ---------------------------------------------------------------------------
// Checks before starting
// ---------------------------------------------------------------------------

if ((load_config()['seed_password'] ?? '') === '') {
    stop("Set 'seed_password' in connection/config.php.");
}
if (seed_moment(db()) === null) {
    stop('There is no mock data to test with.');
}
foreach (['curl', 'openssl', 'mbstring', 'pdo_sqlsrv'] as $extension) {
    extension_loaded($extension) || stop("The PHP extension $extension is missing.");
}

$tests = [];
foreach (['rules', 'pages'] as $group) {
    foreach (glob(__DIR__ . "/$group/*.php") as $file) {
        $tests["$group/" . basename($file, '.php')] = $file;
    }
}
$tests = match (true) {
    $wanted === 'demo' => ['demo' => __DIR__ . '/demo.php'],
    $wanted === 'all' => $tests,
    default => array_filter($tests, fn($name) => str_contains($name, $wanted), ARRAY_FILTER_USE_KEY),
};
$tests || stop("No test matches \"$wanted\".");

$idle = minutes_idle();
if ($idle < 5 && !$isForced) {
    stop('Someone used the app ' . round($idle, 1) . ' minutes ago. Wait 5 minutes, or add --force.');
}
foreach ([8091, 8099, 8465, 8587, 8025] as $port) {
    is_port_free($port) || stop("Port $port is in use. Close what uses it first.");
}

// ---------------------------------------------------------------------------
// The test site: a copy with its own keys, that never sends email or reaches PayMongo
// ---------------------------------------------------------------------------

$days = days_since_seed(db());
putenv("TEST_DAYS=$days");
$temp = sys_get_temp_dir() . '/libsys_tests_' . bin2hex(random_bytes(6));
$site = "$temp/www/testsite/libsys";
$programs = [];

/** Writes the config of the copy. It reads the real one, so no password is copied. */
$configure = function (array $extra = []) use ($root, $site): void {
    $own = $extra + ['qr_key' => bin2hex(random_bytes(20)), 'app_url' => 'http://localhost/testsite/libsys', 'smtp' => ['host' => ''], 'paymongo_secret_key' => ''];
    file_put_contents("$site/connection/config.php", '<?php return ' . var_export($own, true) . ' + require ' . var_export("$root/connection/config.php", true) . ';');
};

register_shutdown_function(function () use (&$programs, $temp): void {
    foreach ($programs as &$program) {
        end_program($program);
    }
    remove_folder($temp);
});

mkdir("$temp/sessions", 0700, true);
mkdir($site, 0700, true);
foreach (['api', 'auth', 'components', 'pages', 'scripts', 'services', 'styles', 'lib'] as $folder) {
    copy_folder("$root/$folder", "$site/$folder");
}
mkdir("$site/connection");
copy("$root/connection/database.php", "$site/connection/database.php");
copy("$root/index.php", "$site/index.php");
$configure();

// A certificate for the fake mail server
$openssl = ['config' => is_file('C:/xampp/apache/conf/openssl.cnf') ? 'C:/xampp/apache/conf/openssl.cnf' : null, 'private_key_bits' => 2048];
$openssl = array_filter($openssl);
$key = openssl_pkey_new($openssl);
$certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'localhost'], $key, $openssl), null, $key, 2, $openssl);
openssl_x509_export($certificate, $certificateText);
openssl_pkey_export($key, $keyText, null, $openssl);
file_put_contents("$temp/mail.pem", $certificateText . $keyText);

// ---------------------------------------------------------------------------
// Running
// ---------------------------------------------------------------------------

$helpers = __DIR__ . '/helpers';
$before = row_counts();
$started = microtime(true);
$total = ['passed' => 0, 'failed' => 0];
echo "Mock data is $days days old. Running ", count($tests), ' test files.', PHP_EOL;

foreach ($tests as $name => $file) {
    $isPage = str_starts_with($name, 'pages/');
    $usesPayMongo = str_contains($name, 'online_payments');
    $testRoot = $isPage || $usesPayMongo ? $site : $root;

    $configure(match (true) {
        $usesPayMongo => ['paymongo_address' => 'http://127.0.0.1:8099', 'paymongo_secret_key' => 'sk_test_pretend'],
        str_contains($name, 'mail_server_down') => ['smtp' => ['host' => '127.0.0.1', 'port' => 9, 'encryption' => 'tls', 'username' => 'm@library.ph', 'password' => 'x', 'from_email' => 'm@library.ph']],
        default => [],
    });

    if ($usesPayMongo) {
        @unlink("$temp/fakepay.json");
        copy("$helpers/fake_paymongo.php", "$temp/fake_paymongo.php");   // it keeps its state next to itself
        $programs['paymongo'] = start([PHP_BINARY, '-S', '127.0.0.1:8099', "$temp/fake_paymongo.php"]);
    }
    if ($name === 'rules/11_mail') {
        foreach ([8465 => 'ssl', 8587 => 'tls', 8025 => 'plain'] as $port => $mode) {
            $programs["mail$port"] = start([PHP_BINARY, "$helpers/fake_mail_server.php", (string) $port, $mode, "$temp/mail.pem", "$temp/mail.txt"]);
        }
    }
    if ($isPage) {
        $programs['site'] = start(
            [PHP_BINARY, '-d', "auto_prepend_file=$helpers/prepend.php", '-d', "session.save_path=$temp/sessions", '-d', "error_log=$temp/site_errors.log", '-S', '127.0.0.1:8091', '-t', "$temp/www"],
            ['LIB_ROOT' => $site]
        );
    }
    if ($programs) {
        sleep(2);
    }

    $arguments = $name === 'rules/11_mail' ? [$root, "$temp/mail.pem", "$temp/mail.txt", $temp] : [$testRoot, "$temp/sessions", "$temp/site_errors.log"];
    $test = start([PHP_BINARY, '-d', 'display_errors=1', $file, ...$arguments], ['LIB_ROOT' => $testRoot], "$temp/output.txt");
    while (proc_get_status($test)['running']) {
        usleep(200000);
    }
    end_program($test);
    foreach (array_keys($programs) as $program) {
        end_program($programs[$program]);
    }
    $programs = [];

    $output = (string) file_get_contents("$temp/output.txt");
    $isDone = preg_match('/^passed (\d+), failed (\d+)(.*)$/m', $output, $result) === 1;
    $isUndone = $isDone && !str_contains($result[3], 'NO');
    $total['passed'] += $isDone ? (int) $result[1] : 0;
    $total['failed'] += $isDone ? (int) $result[2] + ($isUndone ? 0 : 1) : 1;

    echo str_pad($name, 36), $isDone ? "{$result[1]} passed, {$result[2]} failed" . ($isUndone ? '' : ', TABLES CHANGED') : 'DID NOT FINISH', PHP_EOL;
    if ($isVerbose || !$isDone) {
        echo $output, PHP_EOL;
    } else {
        foreach (preg_grep('/^FAIL  /', explode("\n", $output)) as $line) {
            echo '    ', trim($line), PHP_EOL;
        }
    }
}

$changed = array_keys(array_diff_assoc(row_counts(), $before));
echo PHP_EOL, "{$total['passed']} passed, {$total['failed']} failed, in ", round(microtime(true) - $started), ' seconds.', PHP_EOL;
echo $changed
    ? 'Rows changed meanwhile in: ' . implode(', ', $changed) . '. Was someone using the app?' . PHP_EOL
    : 'Row counts are the same as before.' . PHP_EOL;

exit($total['failed'] > 0 || $changed ? 1 : 0);
